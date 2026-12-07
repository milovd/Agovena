<?php

declare(strict_types=1);

use App\Queue\AfterCommitQueueOutbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
 * DI-03: a standard single-server install does not set QUEUE_OUTBOX_FALLBACK_SHARED. The scheduled
 * recovery must still replay database journal entries instead of failing every minute, while
 * writing to an unshared fallback disk stays refused so no job is silently lost.
 */

function outsideTestingForQueueOutbox(callable $callback): mixed
{
    $originalEnvironment = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        return $callback();
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnvironment);
    }
}

test('scheduled queue outbox recovery succeeds outside testing without a shared fallback disk', function () {
    config(['queue.outbox_fallback_shared' => false]);
    Storage::fake('local');
    DB::table('jobs')->delete();
    app(AfterCommitQueueOutbox::class)->store('{"job":"fixture"}', 'default');

    outsideTestingForQueueOutbox(function (): void {
        $this->artisan('agovena:recover-queue-outbox')
            ->expectsOutputToContain('Recovered queue outbox entries=1')
            ->assertSuccessful();
    });

    expect(DB::table('jobs')->count())->toBe(1);
});

test('the queue outbox still refuses to write a fallback entry to an unshared disk outside testing', function () {
    config(['queue.outbox_fallback_shared' => false]);
    Storage::fake('local');

    expect(fn () => outsideTestingForQueueOutbox(
        fn () => app(AfterCommitQueueOutbox::class)->storeFallback('{"job":"fixture"}', 'default'),
    ))->toThrow(RuntimeException::class, 'shared queue outbox fallback disk is required');

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

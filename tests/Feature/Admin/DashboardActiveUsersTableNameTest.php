<?php

declare(strict_types=1);

use App\Agovena\Admin\DashboardMetrics;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The session table name comes from config. A name that must be quoted (a hyphen
 * or a reserved word) used to break the raw MAX() expression and the dashboard
 * silently showed no current sessions.
 */
it('lists current sessions from a session table whose name needs quoting', function (string $table): void {
    Schema::create($table, function (Blueprint $blueprint): void {
        $blueprint->string('id')->primary();
        $blueprint->foreignId('user_id')->nullable()->index();
        $blueprint->longText('payload');
        $blueprint->integer('last_activity')->index();
    });
    config([
        'session.driver' => 'database',
        'session.table' => $table,
        'session.lifetime' => 120,
    ]);

    $user = User::factory()->create();
    $now = now();
    DB::table($table)->insert([
        ['id' => 'older', 'user_id' => $user->id, 'payload' => '', 'last_activity' => $now->copy()->subMinutes(10)->getTimestamp()],
        ['id' => 'latest', 'user_id' => $user->id, 'payload' => '', 'last_activity' => $now->getTimestamp()],
        ['id' => 'stale', 'user_id' => $user->id, 'payload' => '', 'last_activity' => $now->copy()->subMinutes(300)->getTimestamp()],
    ]);

    $data = app(DashboardMetrics::class)->build();

    expect($data['activeUserCount'])->toBe(1)
        ->and($data['activeUsers'])->toHaveCount(1)
        ->and($data['activeUsers'][0]['id'])->toBe($user->id)
        ->and($data['activeUsers'][0]['last_activity']->getTimestamp())->toBe($now->getTimestamp());
})->with(['hyphenated' => ['agovena-sessions'], 'reserved word' => ['group']]);

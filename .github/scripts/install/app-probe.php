<?php

declare(strict_types=1);

/**
 * Probes a finished installation from the inside, as the agovena user, for the install-matrix
 * workflow. It uses only what the store itself runs: the database queue with the running worker,
 * and the scheduler heartbeat written by the systemd timer.
 *
 *   php app-probe.php queue      a job queued now is processed by the running worker
 *   php app-probe.php scheduler  the timer runs schedule:run, which writes a new heartbeat
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

$appDir = getenv('AGOVENA_APP_DIR') ?: '/var/www/agovena';
require $appDir.'/vendor/autoload.php';
$app = require $appDir.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, 'app-probe: '.$e::class.': '.$e->getMessage().PHP_EOL);
    exit(1);
});

$waitFor = static function (callable $done, int $seconds): bool {
    $deadline = time() + $seconds;
    while (time() < $deadline) {
        if ($done()) {
            return true;
        }
        sleep(1);
    }

    return $done();
};

$failedJobs = static function (): void {
    foreach (DB::table('failed_jobs')->orderByDesc('id')->limit(3)->get() as $failed) {
        fwrite(STDERR, 'failed job: '.substr((string) $failed->exception, 0, 800).PHP_EOL);
    }
};

switch ($argv[1] ?? '') {
    case 'queue':
        $key = 'ci-install-queue-proof-'.bin2hex(random_bytes(4));
        Cache::put($key, 'queued', 600);
        // A queued Artisan command: the job class exists in every installation, and the worker
        // proves it ran by removing the key.
        Artisan::queue('cache:forget', ['key' => $key]);
        echo 'Queued a job on connection '.config('queue.default').PHP_EOL;
        if (! $waitFor(static fn (): bool => ! Cache::has($key), 90)) {
            fwrite(STDERR, 'The queue worker did not process the job within 90 seconds. Pending jobs: '.DB::table('jobs')->count().PHP_EOL);
            $failedJobs();
            exit(1);
        }
        echo 'The running queue worker processed the job.'.PHP_EOL;
        exit(0);

    case 'scheduler':
        $key = 'agovena:scheduler:heartbeat';
        Cache::forget($key);
        echo 'Removed the scheduler heartbeat; waiting for the timer to write a new one.'.PHP_EOL;
        if (! $waitFor(static fn (): bool => Cache::get($key) !== null, 130)) {
            fwrite(STDERR, 'No new scheduler heartbeat within 130 seconds: the timer does not run schedule:run.'.PHP_EOL);
            exit(1);
        }
        echo 'The scheduler timer wrote a new heartbeat: '.Cache::get($key).PHP_EOL;
        exit(0);

    default:
        fwrite(STDERR, "Usage: php app-probe.php queue|scheduler\n");
        exit(2);
}

<?php

declare(strict_types=1);

namespace App\Console\Commands\Agovena;

use App\Agovena\Operations\CronStatisticsRecorder;
use App\Agovena\Packages\PackageUpdateChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('agovena:check-package-updates')]
#[Description('Look up newer versions of installed Modules and Extensions without installing them')]
final class CheckPackageUpdatesCommand extends Command
{
    public function handle(PackageUpdateChecker $checker, CronStatisticsRecorder $cron): int
    {
        $result = $checker->check();
        $cron->recordRun('check-package-updates');

        foreach ($result->updates as $id => $version) {
            $this->line(sprintf('Update available: %s %s.', $id, $version));
        }
        foreach ($result->failed as $id) {
            $this->warn(sprintf('Could not check %s; the last known version is kept.', $id));
        }

        $this->info(sprintf(
            'Checked %d package(s), %d update(s) available, %d failed.',
            count($result->checked),
            count($result->updates),
            count($result->failed),
        ));

        return $result->unreachable() ? self::FAILURE : self::SUCCESS;
    }
}

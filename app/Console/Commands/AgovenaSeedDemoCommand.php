<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agovena\Demo\DemoAccountPasswords;
use App\Agovena\Packages\PackageInstaller;
use App\Console\Demo\DemoPackages;
use App\Console\Demo\DemoReset;
use App\Console\Demo\Seeders\DemoAccountSeeder;
use App\Console\Demo\Seeders\DemoCatalogSeeder;
use App\Console\Demo\Seeders\DemoContentSeeder;
use App\Console\Demo\Seeders\DemoFulfilmentSeeder;
use App\Console\Demo\Seeders\DemoOrderSeeder;
use App\Console\Demo\Seeders\DemoStoreSetupSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Resets the local store and fills the official demo dataset. The data itself lives in the
 * seeders under App\Console\Demo, one per domain; this command owns the guards, the order and
 * the transaction.
 */
final class AgovenaSeedDemoCommand extends Command
{
    protected $signature = 'agovena:seed-demo
        {--force : Reset the local store state and replace it with the official demo dataset}
        {--skip-accounts : Skip demo account creation for catalog-only automated tests}';

    protected $description = 'Reset and seed the official local Agovena demo dataset; refuses in production';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to seed demo data in production.');

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $this->error('Demo reset is destructive in a local environment. Re-run with --force.');

            return self::FAILURE;
        }

        $passwords = null;
        $generatedPasswords = false;
        if (! $this->option('skip-accounts')) {
            $demoPassword = $this->demoPassword();
            if ($demoPassword !== null) {
                $passwords = new DemoAccountPasswords($demoPassword, $demoPassword);
            } elseif (! $this->input->isInteractive() || ! $this->hasPrivateTerminal()) {
                $this->error('Demo passwords require a private interactive terminal with normal output (not --quiet/--silent). Use a TTY, set AGOVENA_DEMO_PASSWORD locally, or pass --skip-accounts. No demo data was reset.');

                return self::FAILURE;
            } else {
                $passwords = DemoAccountPasswords::generate();
                $generatedPasswords = true;
            }
        }

        $phase = 'modules';
        try {
            $installer = app(PackageInstaller::class);
            $packages = app(DemoPackages::class);
            $packages->ensureModules($installer);
            $phase = 'extensions';
            $packages->ensureExtensions($installer, fn (string $message) => $this->warn($message));
            $phase = 'reset';
            app(DemoReset::class)->reset();

            $phase = 'seed';
            DB::transaction(function () use ($passwords): void {
                $catalog = app(DemoCatalogSeeder::class)->seed();
                $customer = app(DemoAccountSeeder::class)->seed($passwords);
                $orders = app(DemoOrderSeeder::class)->seed($customer, $catalog);
                app(DemoFulfilmentSeeder::class)->seed($customer, $catalog, $orders);
                app(DemoContentSeeder::class)->seed();
                app(DemoStoreSetupSeeder::class)->seed();
            });
        } catch (Throwable $exception) {
            Log::warning('demo.seed.failed', [
                'phase' => $phase,
                'exception_type' => get_debug_type($exception),
            ]);
            $this->error('Demo seed failed. Review the package configuration and current demo state before retrying.');

            return self::FAILURE;
        }

        $this->info('Official Agovena demo data seeded: catalog, capabilities, customer journeys, orders, invoices, pages and menus.');
        if ($generatedPasswords) {
            $this->warn('Save these credentials in a password manager. They are shown once and replaced on the next reseed.');
            $this->newLine();
            $this->line('Demo customer');
            $this->line('  Email: demo@agovena.com');
            $this->line('  Password: '.$passwords->customer);
            $this->newLine();
            $this->line('Demo admin');
            $this->line('  Email: admin@agovena.com');
            $this->line('  Password: '.$passwords->admin);
        }

        return self::SUCCESS;
    }

    private function hasPrivateTerminal(): bool
    {
        return $this->output->getOutput() instanceof ConsoleOutput
            && $this->output->getVerbosity() >= OutputInterface::VERBOSITY_NORMAL
            && defined('STDIN') && defined('STDOUT')
            && stream_isatty(STDIN) && stream_isatty(STDOUT);
    }

    private function demoPassword(): ?string
    {
        $value = getenv('AGOVENA_DEMO_PASSWORD');
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return $value;
    }
}

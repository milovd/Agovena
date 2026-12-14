<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agovena\Extensions\Compatibility\LegacyExtensionContributions;
use App\Agovena\Extensions\ExtensionManager;
use App\Agovena\Extensions\ExtensionSettingsRepository;
use App\Agovena\Operations\ProviderHealthSummary;
use Closure;
use Illuminate\Console\Command;
use Throwable;

final class AgovenaVerifyProvidersCommand extends Command
{
    protected $signature = 'agovena:verify-providers
                            {extension? : Optional Extension id (e.g. mollie)}
                            {--sandbox : Refuse live credentials where the Extension can detect them (Mollie live_ API keys); connection check only}';

    protected $description = 'Run enabled Extension health checks without creating payments, shipments, or servers';

    public function handle(ProviderHealthSummary $summary, ExtensionManager $extensions, ExtensionSettingsRepository $settings): int
    {
        $filter = $this->argument('extension');
        $filter = is_string($filter) && $filter !== '' ? $filter : null;
        $sandbox = (bool) $this->option('sandbox');

        $guards = $sandbox ? $this->sandboxGuards($extensions, $settings, $filter) : [];

        $this->info('Agovena provider connection checks');
        $this->comment('This only tests connectivity and credentials. It does not place live charges or create remote resources.');
        if ($sandbox) {
            $this->comment($guards === []
                ? 'Sandbox mode: no enabled Extension can detect live credentials, so this is a connection check only.'
                : 'Sandbox mode: live credentials are refused for '.implode(', ', array_keys($guards)).'. Transactional sandbox verification remains a separate operator checklist.');
        }
        $this->newLine();

        if ($filter !== null && ! $extensions->isEnabled($filter)) {
            $this->error("Extension [{$filter}] is not enabled (or not installed).");

            return self::FAILURE;
        }

        $refused = false;
        foreach ($guards as $name => $guard) {
            try {
                $reason = $guard();
            } catch (Throwable) {
                // Fail closed: a guard that cannot tell may be looking at live credentials.
                $reason = "Sandbox mode could not check the {$name} credentials, so they are refused.";
            }
            if ($reason !== null) {
                $this->error($reason);
                $refused = true;
            }
        }
        if ($refused) {
            return self::FAILURE;
        }

        $rows = $summary->rows();
        if ($filter !== null) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['id'] === $filter));
        }

        if ($rows === []) {
            $this->warn($filter !== null
                ? "No health check exposed for Extension [{$filter}]."
                : 'No enabled Extensions expose a health check.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($rows as $row) {
            if (! $row['checked']) {
                $missing = $row['missing'] !== [] ? ' - missing: '.implode(', ', $row['missing']) : '';
                $this->line("<comment>NOT CONFIGURED</comment> {$row['id']} ({$row['category']}){$missing}");
                $failed++;

                continue;
            }

            $status = $row['ok'] ? '<info>OK</info>' : '<error>FAIL</error>';
            $this->line("{$status} {$row['id']} ({$row['category']}) - {$row['message']}");
            if (! $row['ok']) {
                $failed++;
            }
        }

        $this->newLine();
        if ($failed > 0) {
            $this->error("{$failed} provider check(s) failed. Live/sandbox transaction verification was not performed.");

            return self::FAILURE;
        }

        $this->info('Connection checks passed.');
        $this->comment('This command never creates payments. Run one test transaction on your own provider account before accepting customer orders.');

        return self::SUCCESS;
    }

    /**
     * The sandbox guards of the enabled Extensions, by Extension name. An Extension registers its
     * own guard; Core keeps one for Extension releases that predate the guard.
     *
     * @return array<string, Closure(): ?string>
     */
    private function sandboxGuards(ExtensionManager $extensions, ExtensionSettingsRepository $settings, ?string $filter): array
    {
        $legacy = LegacyExtensionContributions::sandboxGuards($settings);
        $guards = [];
        foreach ($extensions->discover() as $manifest) {
            if (($filter !== null && $manifest->id !== $filter) || ! $extensions->isEnabled($manifest->id)) {
                continue;
            }

            $guard = $extensions->context($manifest->id)?->sandboxGuardCallback() ?? $legacy[$manifest->id] ?? null;
            if ($guard !== null) {
                $guards[$manifest->name] = $guard;
            }
        }

        return $guards;
    }
}

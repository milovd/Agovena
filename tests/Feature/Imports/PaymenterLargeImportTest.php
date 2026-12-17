<?php

declare(strict_types=1);

use Agovena\Extensions\PaymenterImporter\PaymenterDatabase;
use Agovena\Extensions\PaymenterImporter\PaymenterSource;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportSources;
use App\Models\Invoice;
use App\Models\SourceImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\PaymenterFixture;

/*
 * A Paymenter database with 1000 customers and 5000 invoices (each paid, with a line and a
 * transaction) imports within a time and memory budget. Budgets are generous for CI runners;
 * the report records the measured numbers.
 */

test('a large Paymenter database imports within time and memory', function () {
    skipWhenExtensionOlderThan('paymenter-importer', '1.0.0', 'the Paymenter importer');
    installAndEnableModule('provisioning');
    installAndEnableExtension('paymenter-importer');

    $path = sys_get_temp_dir().'/agovena-paymenter-large-'.getmypid().'.sqlite';
    $hash = Hash::make('large-password');
    PaymenterFixture::create($path, function (array $rows) use ($hash): array {
        foreach (['users', 'properties', 'orders', 'services', 'service_configs', 'invoices', 'invoice_items', 'invoice_transactions', 'invoice_snapshots', 'adjustment_notes', 'credits', 'tickets', 'ticket_messages', 'coupons', 'coupon_products'] as $table) {
            $rows[$table] = [];
        }
        $invoiceId = 0;
        for ($user = 1; $user <= 1000; $user++) {
            $rows['users'][] = ['id' => $user, 'first_name' => 'Customer', 'last_name' => (string) $user, 'email' => "customer{$user}@example.test", 'role_id' => null, 'email_verified_at' => '2026-01-01 00:00:00', 'password' => $hash, 'tfa_secret' => null, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'];
            $rows['orders'][] = ['id' => $user, 'user_id' => $user, 'currency_code' => 'EUR', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => null];
            $rows['services'][] = ['id' => $user, 'status' => 'active', 'order_id' => $user, 'product_id' => 1, 'user_id' => $user, 'currency_code' => 'EUR', 'quantity' => 1, 'price' => '8.00', 'plan_id' => 1, 'coupon_id' => null, 'expires_at' => '2027-01-01 00:00:00', 'suspend_hold_until' => null, 'subscription_id' => null, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00', 'billing_agreement_id' => null, 'label' => null];
            for ($month = 1; $month <= 5; $month++) {
                $invoiceId++;
                $date = sprintf('2026-%02d-01 00:00:00', $month);
                $rows['invoices'][] = ['id' => $invoiceId, 'number' => (string) $invoiceId, 'status' => 'paid', 'cancellation_reason' => null, 'due_at' => substr($date, 0, 10), 'currency_code' => 'EUR', 'user_id' => $user, 'created_at' => $date, 'updated_at' => $date];
                $rows['invoice_items'][] = ['id' => $invoiceId, 'invoice_id' => $invoiceId, 'price' => '8.00', 'quantity' => 1, 'description' => 'Minecraft 4 GB', 'reference_type' => 'App\\Models\\Service', 'reference_id' => $user, 'created_at' => null, 'updated_at' => null];
                $rows['invoice_transactions'][] = ['id' => $invoiceId, 'invoice_id' => $invoiceId, 'gateway_id' => 1, 'amount' => '8.00', 'refunded_amount' => '0.00', 'fee' => null, 'transaction_id' => "pi_{$invoiceId}", 'status' => 'succeeded', 'created_at' => $date, 'updated_at' => null, 'is_credit_transaction' => 0];
            }
        }

        return $rows;
    });
    $sources = app(ImportSources::class);
    $sources->clear();
    $sources->register(new PaymenterSource(static fn (): PaymenterDatabase => PaymenterDatabase::fromPdo(new PDO('sqlite:'.$path))));

    try {
        $manager = app(SourceImportManager::class);
        $import = $manager->start('paymenter', null);
        $manager->saveConnection($import, ['host' => 'fixture', 'port' => '3306', 'database' => 'paymenter', 'username' => 'reader', 'password' => '']);
        // The dry-run is the same work inside a transaction; the import itself is measured.
        $manager->claim($import, [SourceImport::DRAFT], SourceImport::RUNNING);

        gc_collect_cycles();
        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage(true);
        $started = hrtime(true);
        $manager->runExecute($import->refresh());
        $seconds = (hrtime(true) - $started) / 1e9;
        $memoryGrowth = (memory_get_peak_usage(true) - $memoryBefore) / 1048576;
        $import->refresh();

        fwrite(STDERR, sprintf("\n[paymenter large import] %d records in %.1fs, peak memory growth %.1f MB\n", $import->result['totals']['found'] ?? 0, $seconds, $memoryGrowth));

        expect($import->status)->toBe(SourceImport::COMPLETED, (string) $import->error)
            ->and($import->result['entities']['customer']['imported'])->toBe(1000)
            ->and($import->result['entities']['invoice']['imported'])->toBe(5000)
            ->and($import->result['totals']['failed'])->toBe(0)
            ->and(Invoice::query()->count())->toBeGreaterThanOrEqual(5000)
            ->and(DB::table('payments')->count())->toBeGreaterThanOrEqual(5000)
            ->and($seconds)->toBeLessThan(300.0)
            ->and($memoryGrowth)->toBeLessThan(256.0);
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

<?php

declare(strict_types=1);

use Agovena\Extensions\WhmcsImporter\WhmcsDatabase;
use Agovena\Extensions\WhmcsImporter\WhmcsSource;
use App\Agovena\Imports\Platform\SourceImportManager;
use App\Agovena\Imports\Sources\ImportSources;
use App\Models\Invoice;
use App\Models\SourceImport;
use Illuminate\Support\Facades\DB;
use Tests\Support\SourceDatabaseFixture;

/*
 * A WHMCS database with 1000 clients (each with an order, a monthly service and a domain) and
 * 5000 paid invoices (each with a line and a transaction) imports within a time and memory
 * budget. Budgets are generous for CI runners; the report records the measured numbers.
 */

test('a large WHMCS database imports within time and memory', function () {
    skipWhenExtensionOlderThan('whmcs-importer', '1.0.0', 'the WHMCS importer');
    skipWhenModuleOlderThan('domains', '1.4.0', 'domain imports');
    installAndEnableModules(['provisioning', 'domains']);
    installAndEnableExtension('whmcs-importer');

    $path = sys_get_temp_dir().'/agovena-whmcs-large-'.getmypid().'.sqlite';
    $hash = password_hash('large-password', PASSWORD_BCRYPT, ['cost' => 10]);
    SourceDatabaseFixture::create('whmcs-8.13-documented.json', $path, function (array $rows) use ($hash): array {
        foreach (['tblclients', 'tblusers', 'tblusers_clients', 'tblcontacts', 'tblorders', 'tblhosting', 'tblhostingconfigoptions', 'tblhostingaddons', 'tbldomains',
            'tblinvoices', 'tblinvoiceitems', 'tblaccounts', 'tblcredit', 'tbltickets', 'tblticketreplies', 'tblpromotions'] as $table) {
            $rows[$table] = [];
        }
        $invoiceId = 0;
        for ($client = 1; $client <= 1000; $client++) {
            $rows['tblclients'][] = ['id' => $client, 'firstname' => 'Client', 'lastname' => (string) $client, 'companyname' => '', 'email' => "client{$client}@example.test",
                'address1' => 'Street '.$client, 'address2' => '', 'city' => 'Gent', 'state' => '', 'postcode' => '9000', 'country' => 'BE', 'phonenumber' => '',
                'currency' => 1, 'credit' => '0.00', 'status' => 'Active', 'datecreated' => '2026-01-01'];
            $rows['tblusers'][] = ['id' => $client, 'email' => "client{$client}@example.test", 'password' => $hash, 'email_verified_at' => '2026-01-01 00:00:00'];
            $rows['tblusers_clients'][] = ['id' => $client, 'auth_user_id' => $client, 'client_id' => $client, 'owner' => 1];
            $rows['tblorders'][] = ['id' => $client, 'ordernum' => 2000000000 + $client, 'userid' => $client, 'date' => '2026-01-01 00:00:00', 'amount' => '15.00', 'invoiceid' => 0, 'status' => 'Active'];
            $rows['tblhosting'][] = ['id' => $client, 'userid' => $client, 'orderid' => $client, 'packageid' => 1, 'server' => 1, 'regdate' => '2026-01-01', 'domain' => "client{$client}.example",
                'firstpaymentamount' => '5.00', 'amount' => '5.00', 'billingcycle' => 'Monthly', 'nextduedate' => '2027-01-01', 'domainstatus' => 'Active', 'username' => "c{$client}",
                'dedicatedip' => '', 'termination_date' => '0000-00-00', 'updated_at' => '2026-01-01 00:00:00'];
            $rows['tbldomains'][] = ['id' => $client, 'userid' => $client, 'orderid' => $client, 'type' => 'Register', 'registrationdate' => '2026-01-01', 'domain' => "client{$client}.example",
                'firstpaymentamount' => '10.00', 'recurringamount' => '10.00', 'registrar' => 'exampleregistrar', 'registrationperiod' => 1, 'expirydate' => '2027-01-01',
                'nextduedate' => '2026-12-18', 'status' => 'Active', 'donotrenew' => 0];
            for ($month = 1; $month <= 5; $month++) {
                $invoiceId++;
                $date = sprintf('2026-%02d-01', $month);
                $rows['tblinvoices'][] = ['id' => $invoiceId, 'userid' => $client, 'invoicenum' => 'L-'.$invoiceId, 'date' => $date, 'duedate' => $date, 'datepaid' => $date.' 10:00:00',
                    'subtotal' => '5.00', 'credit' => '0.00', 'tax' => '1.05', 'tax2' => '0.00', 'total' => '6.05', 'taxrate' => '21.000', 'taxrate2' => '0.000', 'status' => 'Paid'];
                $rows['tblinvoiceitems'][] = ['id' => $invoiceId, 'invoiceid' => $invoiceId, 'userid' => $client, 'type' => 'Hosting', 'relid' => $client, 'description' => 'Starter Hosting', 'amount' => '5.00', 'taxed' => 1];
                $rows['tblaccounts'][] = ['id' => $invoiceId, 'userid' => $client, 'currency' => 0, 'gateway' => 'stripe', 'date' => $date.' 10:00:00', 'amountin' => '6.05', 'amountout' => '0.00', 'transid' => 'ch_'.$invoiceId, 'invoiceid' => $invoiceId, 'refundid' => 0];
            }
        }

        return $rows;
    });
    $sources = app(ImportSources::class);
    $sources->clear();
    $sources->register(new WhmcsSource(static fn (): WhmcsDatabase => WhmcsDatabase::fromPdo(new PDO('sqlite:'.$path))));

    try {
        $manager = app(SourceImportManager::class);
        $import = $manager->start('whmcs', null);
        $manager->saveConnection($import, ['host' => 'fixture', 'port' => '3306', 'database' => 'whmcs', 'username' => 'reader', 'password' => '']);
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

        fwrite(STDERR, sprintf("\n[whmcs large import] %d records in %.1fs, peak memory growth %.1f MB\n", $import->result['totals']['found'] ?? 0, $seconds, $memoryGrowth));

        expect($import->status)->toBe(SourceImport::COMPLETED, (string) $import->error)
            ->and($import->result['entities']['customer']['imported'])->toBe(1000)
            ->and($import->result['entities']['invoice']['imported'])->toBe(5000)
            ->and($import->result['entities']['domain']['imported'])->toBe(1000)
            ->and($import->result['entities']['service']['imported'])->toBe(1000)
            ->and($import->result['totals']['failed'])->toBe(0)
            ->and((int) Invoice::query()->where('number', 'like', 'L-%')->sum('total_amount'))->toBe(5000 * 605)
            ->and(DB::table('payments')->count())->toBeGreaterThanOrEqual(5000)
            ->and($seconds)->toBeLessThan(300.0)
            ->and($memoryGrowth)->toBeLessThan(256.0);
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

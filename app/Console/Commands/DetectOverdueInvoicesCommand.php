<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agovena\Webhooks\WebhookEventPublisher;
use App\Agovena\Webhooks\WebhookPayloads;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sends invoice.overdue once for every issued invoice whose due date has passed. Only invoices
 * that became due in the last --days days are looked at, so turning on webhooks on an older store
 * does not flood the endpoint with invoices that were overdue long ago.
 */
final class DetectOverdueInvoicesCommand extends Command
{
    protected $signature = 'agovena:detect-overdue-invoices {--days=30} {--limit=200}';

    protected $description = 'Send the invoice.overdue webhook event once per unpaid invoice past its due date';

    public function handle(WebhookEventPublisher $publisher): int
    {
        $today = now()->startOfDay();
        $days = min(365, max(1, (int) $this->option('days')));
        $limit = min(1000, max(1, (int) $this->option('limit')));

        $markerKey = DB::connection()->getDriverName() === 'sqlite'
            ? "'invoice:' || invoices.id"
            : "CONCAT('invoice:', invoices.id)";

        $invoices = Invoice::query()
            ->where('status', InvoiceStatus::Issued)
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<', $today->toDateString())
            ->whereDate('due_at', '>=', $today->copy()->subDays($days)->toDateString())
            ->whereNotExists(function ($query) use ($markerKey): void {
                $query->select(DB::raw(1))
                    ->from('webhook_event_markers')
                    ->where('event_type', 'invoice.overdue')
                    ->whereRaw('dedupe_key = '.$markerKey);
            })
            ->orderBy('due_at')
            ->limit($limit)
            ->get();

        $sent = 0;
        foreach ($invoices as $invoice) {
            $due = $invoice->due_at;
            if ($due === null) {
                continue;
            }

            $data = WebhookPayloads::invoice($invoice) + [
                'days_overdue' => (int) $due->copy()->startOfDay()->diffInDays($today),
            ];
            if ($publisher->publishOnce('invoice.overdue', 'invoice:'.$invoice->id, $data)) {
                $sent++;
            }
        }

        $this->info('Overdue invoices announced: '.$sent.'.');

        return self::SUCCESS;
    }
}

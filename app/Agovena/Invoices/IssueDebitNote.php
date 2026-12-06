<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use App\Agovena\Audit\AuditLogger;
use App\Enums\DebitNoteStatus;
use App\Models\DebitNote;
use App\Models\DebitNoteItem;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues a numbered debit note: an additional charge that references a paid invoice without
 * rewriting it. Tax follows the invoice snapshot (same rate, same price mode), so the debit note
 * reads like an extra page of the original invoice. It records the document only; collecting the
 * money is a separate step.
 */
final class IssueDebitNote
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 100000;

    public const MAX_UNIT_AMOUNT = 100_000_000_00;

    public function __construct(
        private readonly DebitNoteNumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{label: string, quantity: int, unit_amount: int}>  $lines  Amounts in minor units
     */
    public function handle(Invoice $invoice, User $staff, string $reason, array $lines): DebitNote
    {
        abort_unless($staff->can('invoices.debit'), 403);

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => __('admin.debit_notes.reason_required'),
            ]);
        }

        $lines = $this->normalizedLines($lines);

        return DB::transaction(function () use ($invoice, $staff, $reason, $lines): DebitNote {
            /** @var Invoice $locked */
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $locked->load('items');

            if (! $locked->canIssueDebitNote()) {
                throw ValidationException::withMessages([
                    'invoice' => __('admin.debit_notes.requires_paid_invoice'),
                ]);
            }

            $subtotal = array_sum(array_column($lines, 'line_total_amount'));
            [$tax, $total] = $this->taxAndTotal($locked, $subtotal);

            $debitNote = DebitNote::query()->create([
                'number' => $this->numbers->next(),
                'status' => DebitNoteStatus::Issued,
                'invoice_id' => $locked->id,
                'order_id' => $locked->order_id,
                'customer_id' => $locked->customer_id,
                'created_by' => $staff->id,
                'customer_name' => $locked->customer_name,
                'customer_email' => $locked->customer_email,
                'billing_name' => $locked->billing_name,
                'billing_company' => $locked->billing_company,
                'billing_line1' => $locked->billing_line1,
                'billing_line2' => $locked->billing_line2,
                'billing_city' => $locked->billing_city,
                'billing_region' => $locked->billing_region,
                'billing_postal_code' => $locked->billing_postal_code,
                'billing_country' => $locked->billing_country,
                'billing_phone' => $locked->billing_phone,
                'merchant_name' => $locked->merchant_name,
                'merchant_address' => $locked->merchant_address,
                'merchant_vat_number' => $locked->merchant_vat_number,
                'merchant_company_number' => $locked->merchant_company_number,
                'issued_at' => now()->toDateString(),
                'reason' => $reason,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'tax_rate_name' => $locked->tax_rate_name,
                'tax_rate_bps' => $locked->tax_rate_bps,
                'currency' => $locked->currency,
                'custom_properties_snapshot' => $locked->custom_properties_snapshot,
            ]);

            foreach ($lines as $line) {
                DebitNoteItem::query()->create([
                    'debit_note_id' => $debitNote->id,
                    'label' => $line['label'],
                    'quantity' => $line['quantity'],
                    'unit_amount' => $line['unit_amount'],
                    'line_total_amount' => $line['line_total_amount'],
                    'currency' => $locked->currency,
                ]);
            }

            $debitNote->load('items');

            $this->audit->log('debit_note.issued', $debitNote, [
                'invoice_id' => $locked->id,
                'invoice_number' => $locked->number,
                'total_amount' => $debitNote->total_amount,
            ]);

            return $debitNote;
        });
    }

    /**
     * @param  array<int, array{label: string, quantity: int, unit_amount: int}>  $lines
     * @return list<array{label: string, quantity: int, unit_amount: int, line_total_amount: int}>
     */
    private function normalizedLines(array $lines): array
    {
        $out = [];

        foreach ($lines as $line) {
            $label = trim($line['label']);
            $quantity = $line['quantity'];
            $unitAmount = $line['unit_amount'];

            if ($label === '' || mb_strlen($label) > 255) {
                $this->fail('lines', __('admin.debit_notes.line_label_invalid'));
            }

            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                $this->fail('lines', __('admin.debit_notes.line_quantity_invalid', ['label' => $label]));
            }

            if ($unitAmount < 1 || $unitAmount > self::MAX_UNIT_AMOUNT) {
                $this->fail('lines', __('admin.debit_notes.line_amount_invalid', ['label' => $label]));
            }

            $out[] = [
                'label' => $label,
                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'line_total_amount' => $unitAmount * $quantity,
            ];
        }

        if ($out === []) {
            $this->fail('lines', __('admin.debit_notes.lines_required'));
        }

        if (count($out) > self::MAX_LINES) {
            $this->fail('lines', __('admin.debit_notes.too_many_lines', ['max' => self::MAX_LINES]));
        }

        return $out;
    }

    /**
     * Applies the invoice tax rate in the invoice price mode. Without tax on the invoice the debit
     * note carries none either.
     *
     * @return array{0: int, 1: int} [tax, total]
     */
    private function taxAndTotal(Invoice $invoice, int $subtotal): array
    {
        $rateBps = (int) ($invoice->tax_rate_bps ?? 0);

        if ($rateBps <= 0 || (int) $invoice->tax_amount <= 0) {
            return [0, $subtotal];
        }

        if ($invoice->taxIsAddedOnTop()) {
            $tax = (int) round($subtotal * $rateBps / 10000);

            return [$tax, $subtotal + $tax];
        }

        $net = (int) round($subtotal * 10000 / (10000 + $rateBps));

        return [$subtotal - $net, $subtotal];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

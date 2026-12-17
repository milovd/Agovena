<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use App\Agovena\Audit\AuditLogger;
use App\Agovena\Security\SensitiveDataRedactor;
use App\Agovena\Settings\SettingsRepository;
use App\Enums\InvoiceItemKind;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Events\InvoiceIssued;
use App\Events\InvoicePaid;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class IssueInvoiceFromOrder
{
    public function __construct(
        private readonly InvoiceNumberGenerator $numbers,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Order $order): Invoice
    {
        $existing = $this->currentInvoice($order->id)->first();
        if ($existing !== null) {
            return $existing->load('items');
        }

        $order->loadMissing('items', 'payment');

        return DB::transaction(function () use ($order): Invoice {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $existing = $this->currentInvoice($locked->id)->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing->load('items');
            }

            return $this->issueFor($locked);
        });
    }

    /**
     * The order's live invoice: after a reissue that is the replacement, never the voided original.
     * A void invoice is only returned when nothing else exists, so callers keep refusing to pay it.
     *
     * @return Builder<Invoice>
     */
    private function currentInvoice(int $orderId): Builder
    {
        return Invoice::query()
            ->where('order_id', $orderId)
            ->orderByRaw('case when status = ? then 1 else 0 end', [InvoiceStatus::Void->value])
            ->orderByDesc('id');
    }

    /**
     * Issue a new numbered invoice from the order as it is now. The caller holds the order lock
     * and is responsible for voiding any invoice this one replaces (see ReissueOrderInvoice).
     */
    public function issueFor(Order $locked): Invoice
    {
        $locked->loadMissing('items', 'payment');

        $status = InvoiceStatus::Issued;
        if ($locked->payment?->status === PaymentStatus::Paid) {
            $status = InvoiceStatus::Paid;
        }

        $invoice = Invoice::query()->create([
            'number' => $this->numbers->next(),
            'status' => $status,
            'order_id' => $locked->id,
            'customer_id' => $locked->customer_id,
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
            'merchant_name' => $this->nullableString($this->settings->get('store', 'seller_name'))
                ?? (string) $this->settings->get('general', 'site_name', config('app.name')),
            'merchant_address' => $this->nullableString($this->settings->get('store', 'seller_address')),
            'merchant_vat_number' => $this->nullableString($this->settings->get('store', 'seller_vat_number')),
            'merchant_company_number' => $this->nullableString($this->settings->get('store', 'seller_company_number')),
            'issued_at' => now()->toDateString(),
            'paid_at' => $status === InvoiceStatus::Paid ? ($locked->payment->paid_at ?? now()) : null,
            'due_at' => $locked->due_at?->toDateString(),
            'subtotal_amount' => $locked->subtotal_amount,
            'discount_amount' => $locked->discount_amount,
            'credit_amount' => (int) $locked->credit_amount,
            'tax_amount' => $locked->tax_amount,
            'payment_fee_amount' => (int) $locked->payment_fee_amount,
            'payment_fee_snapshot' => $locked->payment_fee_snapshot,
            'tax_rate_name' => $locked->tax_rate_name,
            'tax_rate_bps' => $locked->tax_rate_bps,
            'total_amount' => $locked->total_amount,
            'currency' => $locked->currency,
            'custom_properties_snapshot' => $locked->custom_properties_snapshot,
        ]);

        foreach ($locked->items as $item) {
            $optionsSnapshot = $item->getAttribute('options_snapshot');
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => InvoiceItemKind::Product,
                'label' => $item->label,
                'quantity' => $item->quantity,
                'unit_amount' => $item->unit_amount,
                'line_total_amount' => $item->line_total_amount,
                'currency' => $item->currency,
                'options_snapshot' => SensitiveDataRedactor::redact(
                    is_array($optionsSnapshot) ? $optionsSnapshot : [],
                ),
            ]);
        }

        if ((int) $locked->shipping_amount > 0) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => InvoiceItemKind::Shipping,
                'label' => $locked->shipping_method_label ?: __('common.shipping'),
                'quantity' => 1,
                'unit_amount' => (int) $locked->shipping_amount,
                'line_total_amount' => (int) $locked->shipping_amount,
                'currency' => $locked->currency,
            ]);
        }

        if ((int) $locked->payment_fee_amount > 0) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => InvoiceItemKind::PaymentFee,
                'label' => __('common.payment_fee'),
                'quantity' => 1,
                'unit_amount' => (int) $locked->payment_fee_amount,
                'line_total_amount' => (int) $locked->payment_fee_amount,
                'currency' => $locked->currency,
            ]);
        }

        if ((int) $locked->discount_amount > 0) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => InvoiceItemKind::Discount,
                'label' => trim(__('common.discount').' '.($locked->discount_code ?: '')),
                'quantity' => 1,
                'unit_amount' => (int) $locked->discount_amount,
                'line_total_amount' => (int) $locked->discount_amount,
                'currency' => $locked->currency,
            ]);
        }

        if ((int) $locked->credit_amount > 0) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => InvoiceItemKind::Credit,
                'label' => __('common.credit'),
                'quantity' => 1,
                'unit_amount' => (int) $locked->credit_amount,
                'line_total_amount' => (int) $locked->credit_amount,
                'currency' => $locked->currency,
            ]);
        }

        $exclusiveTax = (int) $locked->total_amount
            > ((int) $locked->subtotal_amount - (int) $locked->discount_amount - (int) $locked->credit_amount + (int) $locked->shipping_amount);
        if ($exclusiveTax && (int) $locked->tax_amount > 0) {
            InvoiceItem::query()->create([
                'invoice_id' => $invoice->id,
                'kind' => InvoiceItemKind::Tax,
                'label' => $locked->tax_rate_name ?: __('common.tax'),
                'quantity' => 1,
                'unit_amount' => (int) $locked->tax_amount,
                'line_total_amount' => (int) $locked->tax_amount,
                'currency' => $locked->currency,
            ]);
        }

        $invoice = $invoice->load('items');

        $this->audit->log('invoice.issued', $invoice, [
            'invoice_number' => $invoice->number,
            'order_id' => $locked->id,
            'total_amount' => $invoice->total_amount,
        ]);

        InvoiceIssued::dispatch($invoice);
        if ($invoice->status === InvoiceStatus::Paid) {
            InvoicePaid::dispatch($invoice);
        }

        return $invoice;
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}

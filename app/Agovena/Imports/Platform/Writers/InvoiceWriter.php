<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Agovena\Settings\SettingsRepository;
use App\Enums\InvoiceItemKind;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Invoices keep the number the customer received (plus the merchant's optional prefix) and
 * their exact total. Every invoice belongs to an order: the source order, or a historical order
 * created for it, as Agovena does for a renewal. A paid invoice gets a historical payment with
 * one attempt per source transaction; nothing is charged and no gateway is called.
 */
final class InvoiceWriter implements RecordWriter
{
    public function __construct(
        private readonly OrderWriter $orders,
        private readonly SettingsRepository $settings,
    ) {}

    public function entity(): string
    {
        return 'invoice';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $data = $record->data;
        $number = self::prefix($context).RecordValues::string($data, 'number', 'Invoice number', 64);
        $this->assertNumberIsFree($number);

        $customer = $context->references->customer($data['customer'] ?? null);
        $currency = RecordValues::currency($data, 'currency', 'Invoice currency');
        $status = InvoiceStatus::tryFrom((string) ($data['status'] ?? ''));
        if ($status === null) {
            throw new InvalidArgumentException('Invoice status is invalid.');
        }
        $issuedAt = RecordValues::date($data, 'issued_at', 'Invoice date')
            ?? throw new InvalidArgumentException('Invoice date is required.');

        [$lines, $subtotal, $discount] = $this->lines($data);
        $bps = RecordValues::optionalInt($data, 'tax_rate_bps', 'Tax rate', 0, 100000) ?? 0;
        $includesTax = RecordValues::bool($data, 'prices_include_tax', true);
        $sourceTax = RecordValues::optionalInt($data, 'tax_amount', 'Invoice tax');
        $credit = RecordValues::optionalInt($data, 'credit_amount', 'Invoice credit') ?? 0;
        $net = $subtotal - $discount;
        if ($net < 0) {
            throw new InvalidArgumentException('Invoice discounts exceed its lines.');
        }
        if ($sourceTax !== null) {
            // The tax the source charged (it may round per line or have two tax levels).
            $tax = $sourceTax;
            $total = $includesTax ? $net : $net + $tax;
        } elseif ($bps === 0) {
            $tax = 0;
            $total = $net;
        } elseif ($includesTax) {
            $tax = $net - intdiv($net * 10000 + intdiv(10000 + $bps, 2), 10000 + $bps);
            $total = $net;
        } else {
            $tax = intdiv($net * $bps + 5000, 10000);
            $total = $net + $tax;
        }
        if ($credit > $total) {
            throw new InvalidArgumentException('Invoice credit exceeds its total.');
        }
        $total -= $credit;
        $expectedTotal = RecordValues::optionalInt($data, 'expected_total', 'Invoice total', PHP_INT_MIN);
        if ($expectedTotal !== null && $expectedTotal !== $total) {
            throw new InvalidArgumentException('The invoice total does not add up from its lines, tax and credit as the source stored them, so it is not imported.');
        }
        if ($credit > 0) {
            $lines[] = ['kind' => InvoiceItemKind::Credit, 'label' => __('common.credit'), 'quantity' => 1, 'unit_amount' => $credit, 'product_id' => null];
        }

        $transactions = $this->transactions($data);
        $paidAt = $status === InvoiceStatus::Paid
            ? (RecordValues::date($data, 'paid_at', 'Invoice payment date') ?? $this->lastPaidAt($transactions) ?? $issuedAt)
            : null;

        $extra = [];
        $order = $context->references->optionalOrder($data['order'] ?? null);
        if ($order !== null && (int) $order->customer_id !== (int) $customer->id) {
            throw new InvalidArgumentException('Invoice customer does not match its order.');
        }
        if ($order === null) {
            $order = $this->orders->create(
                $customer,
                RecordValues::string($data, 'order_number', 'Invoice order number', 64),
                $currency,
                match ($status) {
                    InvoiceStatus::Paid => OrderStatus::Paid,
                    InvoiceStatus::Void => OrderStatus::Cancelled,
                    InvoiceStatus::Issued => OrderStatus::Pending,
                },
                $issuedAt,
                array_values(array_map(static fn (array $line): array => [
                    'product_id' => $line['product_id'],
                    'label' => $line['label'],
                    'quantity' => $line['quantity'],
                    'unit_amount' => $line['unit_amount'],
                    'options' => [],
                ], array_filter($lines, static fn (array $line): bool => $line['kind'] === InvoiceItemKind::Product))),
                $context->externalId('invoice-order:'.$record->id),
                $this->billing($data),
            );
            $extra[] = ['entity' => 'order', 'id' => 'invoice-'.$record->id, 'model_type' => Order::class, 'model_id' => (int) $order->id];
        }

        $billing = $this->billing($data);
        $invoice = Invoice::query()->create([
            'number' => $number,
            'status' => $status,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'billing_name' => $billing['name'] ?? $order->billing_name ?? $customer->name,
            'billing_company' => $billing['company'] ?? $order->billing_company,
            'billing_line1' => $billing['line1'] ?? $order->billing_line1,
            'billing_line2' => $billing['line2'] ?? $order->billing_line2,
            'billing_city' => $billing['city'] ?? $order->billing_city,
            'billing_region' => $billing['region'] ?? $order->billing_region,
            'billing_postal_code' => $billing['postal_code'] ?? $order->billing_postal_code,
            'billing_country' => $billing['country'] ?? $order->billing_country,
            'billing_phone' => $billing['phone'] ?? $order->billing_phone,
            'issued_at' => $issuedAt,
            'due_at' => RecordValues::date($data, 'due_at', 'Invoice due date'),
            'subtotal_amount' => $subtotal,
            'discount_amount' => $discount,
            'credit_amount' => $credit,
            'tax_amount' => $tax,
            'tax_rate_name' => $bps > 0 ? RecordValues::optionalString($data, 'tax_rate_name') : null,
            'tax_rate_bps' => $bps > 0 ? $bps : null,
            'payment_fee_amount' => 0,
            'total_amount' => $total,
            'currency' => $currency,
            'paid_at' => $paidAt,
        ]);
        foreach ($lines as $line) {
            $invoice->items()->create([
                'kind' => $line['kind'],
                'label' => $line['label'],
                'quantity' => $line['quantity'],
                'unit_amount' => $line['unit_amount'],
                'line_total_amount' => $line['quantity'] * $line['unit_amount'],
                'currency' => $currency,
            ]);
        }

        $warnings = [];
        $succeeded = array_filter($transactions, static fn (array $transaction): bool => $transaction['succeeded']);
        if ($status === InvoiceStatus::Paid) {
            $payment = $this->payment($order, $invoice, $succeeded, $context->externalId('invoice:'.$record->id), $paidAt);
            if ($payment !== null) {
                $extra[] = ['entity' => 'invoice', 'id' => $record->id.'-payment', 'model_type' => Payment::class, 'model_id' => (int) $payment->id];
            }
        } elseif ($status === InvoiceStatus::Issued && $succeeded !== []) {
            $warnings[] = 'partial_payment_not_imported';
        }

        return new WrittenRecord(Invoice::class, (int) $invoice->id, extra: $extra, warnings: $warnings);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        if ($modelType === Payment::class) {
            $this->rollbackPayment($modelId, $importedAt);

            return;
        }

        $invoice = Invoice::query()->find($modelId);
        if ($invoice === null) {
            return;
        }
        if (! RecordValues::unchangedSince($invoice, $importedAt)
            || $invoice->creditNotes()->exists()
            || $invoice->debitNotes()->exists()
            || $invoice->refunds()->exists()) {
            RecordValues::refuse('Invoice '.$invoice->number);
        }

        // Invoices and their lines refuse deletion through the model, because an issued document
        // must stay. This one is an unchanged copy of a document the source issued; removing it
        // is what lets the merchant import again with the same numbers.
        DB::table('invoice_items')->where('invoice_id', $invoice->id)->delete();
        DB::table('invoices')->where('id', $invoice->id)->delete();
    }

    /** The merchant's prefix for imported invoice numbers (letters, digits, dash, slash, underscore). */
    public static function prefix(WriteContext $context): string
    {
        $prefix = (string) $context->option('invoice_prefix', '');

        return preg_match('/\A[A-Za-z0-9_\/-]{0,16}\z/', $prefix) === 1 ? $prefix : '';
    }

    private function assertNumberIsFree(string $number): void
    {
        if (Invoice::query()->where('number', $number)->exists()) {
            throw new ImportConflict('invoice_number', 'An invoice with this number already exists.');
        }
        $ownPrefix = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $this->settings->get('store', 'invoice_number_prefix', 'INV')) ?: 'INV');
        if (preg_match('/\A'.preg_quote($ownPrefix, '/').'-\d{4}-\d+\z/i', $number) === 1) {
            throw new ImportConflict('invoice_series', 'This number has the form of the store\'s own invoice series.');
        }
    }

    /**
     * Lines as the source priced them. Negative source lines (discounts) become one discount
     * line, because Agovena amounts are never negative.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: list<array{kind: InvoiceItemKind, label: string, quantity: int, unit_amount: int, product_id: int|null}>, 1: int, 2: int}
     */
    private function lines(array $data): array
    {
        $lines = [];
        $subtotal = 0;
        $discount = 0;
        foreach (RecordValues::list($data, 'items', 'Invoice items', required: true) as $item) {
            $label = RecordValues::string($item, 'label', 'Invoice item label');
            $quantity = RecordValues::int($item, 'quantity', 'Invoice item quantity', 1);
            $unit = RecordValues::int($item, 'unit_amount', 'Invoice item amount', PHP_INT_MIN);
            if ($unit < 0) {
                $discount += -$unit * $quantity;

                continue;
            }
            $subtotal += $unit * $quantity;
            $lines[] = [
                'kind' => InvoiceItemKind::Product,
                'label' => mb_substr($label, 0, 255),
                'quantity' => $quantity,
                'unit_amount' => $unit,
                'product_id' => null,
            ];
        }
        if ($discount > 0) {
            $lines[] = ['kind' => InvoiceItemKind::Discount, 'label' => __('imports.discount_line'), 'quantity' => 1, 'unit_amount' => $discount, 'product_id' => null];
        }

        return [$lines, $subtotal, $discount];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{succeeded: bool, amount: int, refunded: int, reference: string|null, gateway: string, paid_at: Carbon|null}>
     */
    private function transactions(array $data): array
    {
        $rows = [];
        foreach (RecordValues::list($data, 'transactions', 'Invoice transactions') as $transaction) {
            $gateway = strtolower((string) preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string) RecordValues::optionalString($transaction, 'gateway', 32)));
            $rows[] = [
                'succeeded' => ($transaction['status'] ?? 'succeeded') === 'succeeded',
                'amount' => RecordValues::int($transaction, 'amount', 'Transaction amount'),
                'refunded' => RecordValues::optionalInt($transaction, 'refunded_amount', 'Transaction refund') ?? 0,
                'reference' => RecordValues::optionalString($transaction, 'reference'),
                'gateway' => trim($gateway, '_') !== '' ? trim($gateway, '_') : 'import',
                'paid_at' => RecordValues::date($transaction, 'paid_at', 'Transaction date'),
            ];
        }

        return $rows;
    }

    /** @param  list<array{succeeded: bool, amount: int, refunded: int, reference: string|null, gateway: string, paid_at: Carbon|null}>  $transactions */
    private function lastPaidAt(array $transactions): ?Carbon
    {
        $dates = array_filter(array_map(static fn (array $transaction): ?Carbon => $transaction['succeeded'] ? $transaction['paid_at'] : null, $transactions));
        if ($dates === []) {
            return null;
        }
        usort($dates, static fn (Carbon $a, Carbon $b): int => $a <=> $b);

        return end($dates);
    }

    /**
     * @param  array<int, array{succeeded: bool, amount: int, refunded: int, reference: string|null, gateway: string, paid_at: Carbon|null}>  $succeeded
     */
    private function payment(Order $order, Invoice $invoice, array $succeeded, string $key, DateTimeInterface $paidAt): ?Payment
    {
        if ($order->payment()->exists()) {
            return null;
        }
        $total = (int) $invoice->total_amount;
        $refunded = min($total, array_sum(array_column($succeeded, 'refunded')));
        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'amount' => $total,
            'currency' => $invoice->currency,
            'method' => 'import',
            'status' => match (true) {
                $refunded === 0 => PaymentStatus::Paid,
                $refunded >= $total => PaymentStatus::Refunded,
                default => PaymentStatus::PartiallyRefunded,
            },
            'paid_at' => $paidAt,
            'reference' => array_values($succeeded)[0]['reference'] ?? null,
        ]);

        foreach (array_values($succeeded) as $index => $transaction) {
            $at = $transaction['paid_at'] ?? $paidAt;
            PaymentAttempt::query()->create([
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'gateway_id' => $transaction['gateway'],
                'status' => PaymentAttemptStatus::Succeeded,
                'external_id' => $transaction['reference'],
                'amount' => $transaction['amount'],
                'currency' => $invoice->currency,
                'idempotency_key' => 'import:'.$key.':'.$index,
                'request_meta' => ['source' => 'import'],
                'initiated_at' => $at,
                'completed_at' => $at,
            ]);
            if ($transaction['refunded'] > 0) {
                Refund::query()->create([
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'invoice_id' => $invoice->id,
                    'amount' => min($transaction['refunded'], $transaction['amount']),
                    'currency' => $invoice->currency,
                    'status' => RefundStatus::Completed,
                    'reason' => 'Historical refund imported.',
                    'completed_at' => $at,
                ]);
            }
        }

        if ($order->status === OrderStatus::Pending) {
            $order->forceFill(['status' => OrderStatus::Paid])->saveQuietly();
        }

        return $payment;
    }

    private function rollbackPayment(int $paymentId, DateTimeInterface $importedAt): void
    {
        $payment = Payment::query()->find($paymentId);
        if ($payment === null) {
            return;
        }
        if (! RecordValues::unchangedSince($payment, $importedAt)
            || $payment->attempts()->where(fn ($query) => $query->whereNull('idempotency_key')->orWhere('idempotency_key', 'not like', 'import:%'))->exists()
            || $payment->refunds()->where('reason', '!=', 'Historical refund imported.')->exists()) {
            RecordValues::refuse('Payment');
        }
        $payment->refunds()->delete();
        $payment->attempts()->delete();
        $payment->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function billing(array $data): array
    {
        $billing = RecordValues::map($data, 'billing');
        $columns = [];
        foreach (['name', 'company', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone'] as $key) {
            $value = RecordValues::optionalString($billing, $key);
            if ($value !== null) {
                $columns[$key] = $key === 'country' ? strtoupper(mb_substr($value, 0, 2)) : $value;
            }
        }

        return $columns;
    }
}

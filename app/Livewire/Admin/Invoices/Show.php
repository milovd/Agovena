<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Invoices;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Invoices\DeleteInvoice;
use App\Agovena\Invoices\UpdateInvoice;
use App\Agovena\Invoices\VoidInvoice;
use App\Agovena\Payments\RecordRefund;
use App\Livewire\Concerns\RequiresRecentPassword;
use App\Models\Invoice;
use App\Models\User;
use App\Support\MoneyFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;

/**
 * The one invoice page: the financial snapshot stays read-only, the administrative details
 * (customer, billing address, seller, due date) are corrected in place with one save.
 */
final class Show extends Component
{
    use AuthorizesRequests;
    use RequiresRecentPassword;

    public Invoice $invoice;

    public string $refundAmount = '';

    public string $refundReason = '';

    public string $refundCreditNoteId = '';

    public bool $confirmingVoid = false;

    public bool $confirmingRefund = false;

    public bool $confirmingDelete = false;

    public string $customerName = '';

    public string $customerEmail = '';

    public string $billingName = '';

    public string $billingCompany = '';

    public string $billingLine1 = '';

    public string $billingLine2 = '';

    public string $billingCity = '';

    public string $billingRegion = '';

    public string $billingPostalCode = '';

    public string $billingCountry = '';

    public string $billingPhone = '';

    public string $merchantName = '';

    public string $merchantAddress = '';

    public string $dueAt = '';

    public function mount(Invoice $invoice): void
    {
        $this->authorize('invoices.view');
        $this->refreshInvoice($invoice);
        $this->fillFromInvoice();
    }

    public function save(UpdateInvoice $update): void
    {
        $this->authorize('invoices.update');

        $data = $this->validate([
            'customerName' => ['required', 'string', 'max:255'],
            'customerEmail' => ['required', 'email', 'max:255'],
            'billingName' => ['nullable', 'string', 'max:255'],
            'billingCompany' => ['nullable', 'string', 'max:255'],
            'billingLine1' => ['nullable', 'string', 'max:255'],
            'billingLine2' => ['nullable', 'string', 'max:255'],
            'billingCity' => ['nullable', 'string', 'max:255'],
            'billingRegion' => ['nullable', 'string', 'max:255'],
            'billingPostalCode' => ['nullable', 'string', 'max:32'],
            'billingCountry' => ['nullable', 'string', 'size:2'],
            'billingPhone' => ['nullable', 'string', 'max:64'],
            'merchantName' => ['nullable', 'string', 'max:255'],
            'merchantAddress' => ['nullable', 'string', 'max:2000'],
            'dueAt' => ['nullable', 'date'],
        ]);

        $update->handle($this->invoice, [
            'customer_name' => trim($data['customerName']),
            'customer_email' => trim($data['customerEmail']),
            'billing_name' => $this->nullableTrim($data['billingName']),
            'billing_company' => $this->nullableTrim($data['billingCompany']),
            'billing_line1' => $this->nullableTrim($data['billingLine1']),
            'billing_line2' => $this->nullableTrim($data['billingLine2']),
            'billing_city' => $this->nullableTrim($data['billingCity']),
            'billing_region' => $this->nullableTrim($data['billingRegion']),
            'billing_postal_code' => $this->nullableTrim($data['billingPostalCode']),
            'billing_country' => $this->nullableUpper($data['billingCountry']),
            'billing_phone' => $this->nullableTrim($data['billingPhone']),
            'merchant_name' => $this->nullableTrim($data['merchantName']),
            'merchant_address' => $this->nullableTrim($data['merchantAddress']),
            'due_at' => $data['dueAt'] !== '' ? $data['dueAt'] : null,
        ]);

        $this->refreshInvoice($this->invoice);
        $this->fillFromInvoice();
        session()->flash('status', __('admin.invoices.updated'));
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->fillFromInvoice();
    }

    public function startDelete(): void
    {
        $this->authorize('invoices.delete');
        $this->confirmingDelete = true;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDelete = false;
    }

    public function deleteInvoice(DeleteInvoice $delete): void
    {
        $this->authorize('invoices.delete');

        if (! $this->requireRecentPassword('deleteInvoice')) {
            return;
        }

        /** @var User $staff */
        $staff = Auth::user();

        try {
            $delete->handle($this->invoice, $staff);
        } catch (ValidationException $exception) {
            $this->confirmingDelete = false;
            session()->flash('error', $exception->errors()['invoice'][0] ?? $exception->getMessage());

            return;
        }

        session()->flash('status', __('admin.invoices.deleted'));
        $this->redirect(route('admin.invoices.index'), navigate: true);
    }

    public function startVoid(): void
    {
        $this->authorize('invoices.void');
        $this->confirmingVoid = true;
    }

    public function cancelVoid(): void
    {
        $this->confirmingVoid = false;
    }

    public function voidInvoice(VoidInvoice $action): void
    {
        $this->authorize('invoices.void');

        if (! $this->requireRecentPassword('voidInvoice')) {
            return;
        }

        /** @var User $staff */
        $staff = Auth::user();
        $action->handle($this->invoice, $staff);
        $this->refreshInvoice($this->invoice);
        $this->confirmingVoid = false;
        session()->flash('status', __('admin.invoices.voided'));
    }

    public function startRefund(): void
    {
        $this->authorize('payments.refund');
        $this->resetErrorBag();
        $this->confirmingRefund = true;
    }

    public function cancelRefund(): void
    {
        $this->confirmingRefund = false;
    }

    public function recordRefund(RecordRefund $action): void
    {
        $this->authorize('payments.refund');

        if (! $this->requireRecentPassword('recordRefund')) {
            return;
        }

        $payment = $this->invoice->order?->payment;
        abort_unless($payment !== null, 404);

        $this->resetErrorBag();

        try {
            $amount = MoneyFormatter::minorFromMajorInput($this->refundAmount, $payment->currency);
        } catch (InvalidArgumentException $e) {
            $this->addError('refundAmount', $e->getMessage());

            return;
        }

        /** @var User $staff */
        $staff = Auth::user();
        $creditNoteId = $this->refundCreditNoteId !== '' ? (int) $this->refundCreditNoteId : null;

        try {
            $action->handle(
                $payment,
                $staff,
                $amount,
                $this->refundReason,
                $creditNoteId,
            );
        } catch (ValidationException $e) {
            // The action names its fields for the API ("amount", "reason"). The dialog names them after its
            // own inputs, and anything else (the payment cannot be refunded) is shown at the top of the dialog.
            $fields = [
                'amount' => 'refundAmount',
                'reason' => 'refundReason',
                'credit_note_id' => 'refundCreditNoteId',
            ];
            foreach ($e->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($fields[$key] ?? 'refundPayment', $message);
                }
            }

            return;
        }

        $this->refreshInvoice($this->invoice);
        $this->confirmingRefund = false;
        $this->refundAmount = '';
        $this->refundReason = '';
        $this->refundCreditNoteId = '';
        session()->flash('status', __('admin.refunds.recorded'));
    }

    public function render(AdminRegistrar $admin): View
    {
        $this->authorize('invoices.view');
        $user = Auth::user();
        $payment = $this->invoice->order?->payment;

        return view('livewire.admin.invoices.show', [
            'invoice' => $this->invoice,
            'canVoid' => $user?->can('invoices.void') === true && $this->invoice->canVoid(),
            'canCredit' => $user?->can('invoices.credit') === true && $this->invoice->canIssueCreditNote(),
            'canDebit' => $user?->can('invoices.debit') === true && $this->invoice->canIssueDebitNote(),
            'canRefund' => $user?->can('payments.refund') === true
                && $payment !== null
                && $payment->remainingRefundable() > 0,
            'canDelete' => $user?->can('invoices.delete') === true,
            'canUpdate' => $user?->can('invoices.update') === true,
            'isDirty' => $this->formState() !== $this->invoiceState(),
            'payment' => $payment,
        ])->layout('layouts.admin', [
            'title' => __('admin.invoices.show_title', ['number' => $this->invoice->number]),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    private function refreshInvoice(Invoice $invoice): void
    {
        $this->invoice = $invoice->fresh(['items', 'order.payment', 'creditNotes', 'debitNotes', 'refunds']) ?? $invoice;
    }

    private function fillFromInvoice(): void
    {
        foreach ($this->invoiceState() as $property => $value) {
            $this->{$property} = $value;
        }
    }

    /**
     * The editable fields as stored on the invoice, keyed by component property.
     *
     * @return array<string, string>
     */
    private function invoiceState(): array
    {
        $invoice = $this->invoice;

        return [
            'customerName' => $invoice->customer_name,
            'customerEmail' => $invoice->customer_email,
            'billingName' => (string) ($invoice->billing_name ?? ''),
            'billingCompany' => (string) ($invoice->billing_company ?? ''),
            'billingLine1' => (string) ($invoice->billing_line1 ?? ''),
            'billingLine2' => (string) ($invoice->billing_line2 ?? ''),
            'billingCity' => (string) ($invoice->billing_city ?? ''),
            'billingRegion' => (string) ($invoice->billing_region ?? ''),
            'billingPostalCode' => (string) ($invoice->billing_postal_code ?? ''),
            'billingCountry' => (string) ($invoice->billing_country ?? ''),
            'billingPhone' => (string) ($invoice->billing_phone ?? ''),
            'merchantName' => (string) ($invoice->merchant_name ?? ''),
            'merchantAddress' => (string) ($invoice->merchant_address ?? ''),
            'dueAt' => $invoice->due_at?->format('Y-m-d') ?? '',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function formState(): array
    {
        $state = [];
        foreach (array_keys($this->invoiceState()) as $property) {
            $state[$property] = (string) $this->{$property};
        }

        return $state;
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function nullableUpper(?string $value): ?string
    {
        $value = $this->nullableTrim($value);

        return $value === null ? null : strtoupper($value);
    }
}

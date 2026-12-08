<?php

declare(strict_types=1);

namespace App\Livewire\Admin\DebitNotes;

use App\Agovena\Admin\AdminRegistrar;
use App\Agovena\Invoices\IssueDebitNote;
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

final class Create extends Component
{
    use AuthorizesRequests;
    use RequiresRecentPassword;

    public Invoice $invoice;

    public string $reason = '';

    /** @var list<array{label: string, quantity: string, amount: string}> */
    public array $lines = [];

    public bool $confirming = false;

    public function mount(Invoice $invoice): void
    {
        $this->authorize('invoices.debit');
        abort_unless($invoice->canIssueDebitNote(), 404);

        $this->invoice = $invoice;
        $this->addLine();
    }

    public function addLine(): void
    {
        if (count($this->lines) >= IssueDebitNote::MAX_LINES) {
            return;
        }

        $this->lines[] = ['label' => '', 'quantity' => '1', 'amount' => ''];
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) <= 1) {
            return;
        }

        $lines = $this->lines;
        unset($lines[$index]);
        $this->lines = array_values($lines);
    }

    public function startConfirm(): void
    {
        $this->authorize('invoices.debit');
        $this->validateForm();
        $this->parsedLines();
        $this->confirming = true;
    }

    public function cancelConfirm(): void
    {
        $this->confirming = false;
    }

    public function issue(IssueDebitNote $action): mixed
    {
        $this->authorize('invoices.debit');
        $this->validateForm();

        if (! $this->requireRecentPassword('issue')) {
            return null;
        }

        /** @var User $staff */
        $staff = Auth::user();

        $debitNote = $action->handle($this->invoice, $staff, $this->reason, $this->parsedLines());

        session()->flash('status', __('admin.debit_notes.issued'));

        return $this->redirect(route('admin.debit-notes.show', $debitNote), navigate: true);
    }

    public function render(AdminRegistrar $admin): View
    {
        $this->authorize('invoices.debit');

        return view('livewire.admin.debit-notes.create', [
            'invoice' => $this->invoice,
            'maxLines' => IssueDebitNote::MAX_LINES,
        ])->layout('layouts.admin', [
            'title' => __('admin.debit_notes.create_title', ['number' => $this->invoice->number]),
            'navigation' => $admin->navigationItems(),
        ]);
    }

    private function validateForm(): void
    {
        $this->validate([
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:'.IssueDebitNote::MAX_LINES],
            'lines.*.label' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:'.IssueDebitNote::MAX_QUANTITY],
            'lines.*.amount' => ['required', 'string', 'max:32'],
        ]);
    }

    /**
     * Converts the typed unit prices to minor units. A parse error stays on the line it belongs to.
     *
     * @return list<array{label: string, quantity: int, unit_amount: int}>
     */
    private function parsedLines(): array
    {
        $out = [];
        $hasError = false;

        foreach ($this->lines as $index => $line) {
            try {
                $amount = MoneyFormatter::minorFromMajorInput($line['amount'], $this->invoice->currency);
            } catch (InvalidArgumentException $e) {
                $this->addError("lines.{$index}.amount", $e->getMessage());
                $hasError = true;

                continue;
            }

            $out[] = [
                'label' => $line['label'],
                'quantity' => (int) $line['quantity'],
                'unit_amount' => $amount,
            ];
        }

        if ($hasError) {
            $this->confirming = false;
            throw ValidationException::withMessages($this->getErrorBag()->toArray());
        }

        return $out;
    }
}

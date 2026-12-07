<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Invoices\IssueCreditNote;
use App\Agovena\Invoices\IssueDebitNote;
use App\Http\Requests\Api\V1\Admin\IssueCreditNoteRequest;
use App\Http\Requests\Api\V1\Admin\IssueDebitNoteRequest;
use App\Http\Resources\Api\V1\Admin\AdminCreditNoteResource;
use App\Http\Resources\Api\V1\Admin\AdminDebitNoteResource;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Credit and debit notes against an invoice, issued through the same Core actions
 * as the Admin credit note and debit note screens.
 */
final class InvoiceDocumentsController
{
    public function creditNote(IssueCreditNoteRequest $request, Invoice $invoice, IssueCreditNote $issue): JsonResponse
    {
        $quantities = null;
        $items = $request->validated('items');
        if (is_array($items)) {
            $quantities = [];
            foreach ($items as $item) {
                $quantities[(int) $item['invoice_item_id']] = (int) $item['quantity'];
            }
        }

        $creditNote = $issue->handle($invoice, $this->staff($request), (string) $request->validated('reason'), $quantities);

        return (new AdminCreditNoteResource($creditNote->load('items')))->response()->setStatusCode(201);
    }

    public function debitNote(IssueDebitNoteRequest $request, Invoice $invoice, IssueDebitNote $issue): JsonResponse
    {
        $lines = [];
        foreach ((array) $request->validated('lines') as $line) {
            $lines[] = [
                'label' => (string) $line['label'],
                'quantity' => (int) $line['quantity'],
                'unit_amount' => (int) $line['unit_amount'],
            ];
        }

        $debitNote = $issue->handle($invoice, $this->staff($request), (string) $request->validated('reason'), $lines);

        return (new AdminDebitNoteResource($debitNote->load('items')))->response()->setStatusCode(201);
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}

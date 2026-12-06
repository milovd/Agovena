<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agovena\Invoices\RenderDebitNoteDocument;
use App\Models\DebitNote;
use Illuminate\Http\Response;

/**
 * Staff-only for now: debit notes are not yet shown in the customer account.
 */
final class DebitNoteDocumentController
{
    public function print(DebitNote $debitNote, RenderDebitNoteDocument $documents): Response
    {
        abort_unless(auth()->user()?->can('invoices.view') === true, 403);

        return response($documents->html($debitNote), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    public function pdf(DebitNote $debitNote, RenderDebitNoteDocument $documents): Response
    {
        abort_unless(auth()->user()?->can('invoices.view') === true, 403);

        return $documents->download($debitNote);
    }
}

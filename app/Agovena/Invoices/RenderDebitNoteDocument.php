<?php

declare(strict_types=1);

namespace App\Agovena\Invoices;

use App\Models\DebitNote;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

final class RenderDebitNoteDocument
{
    private const VIEW = 'debit-notes.document';

    public function html(DebitNote $debitNote): string
    {
        return view(self::VIEW, [
            'debitNote' => $debitNote->loadMissing(['items', 'invoice']),
            'printable' => true,
        ])->render();
    }

    public function download(DebitNote $debitNote): Response
    {
        return Pdf::loadView(self::VIEW, [
            'debitNote' => $debitNote->loadMissing(['items', 'invoice']),
            'printable' => false,
        ])->setPaper('a4')->download($debitNote->number.'.pdf');
    }
}

{{-- Core debit note document. Uses the same invoice design as invoices and credit notes. --}}
@include('invoices.layout', [
    'document' => \App\Agovena\Invoices\InvoiceDocumentData::fromDebitNote($debitNote),
    'design' => $design ?? app(\App\Agovena\Invoices\InvoiceDesignRepository::class)->current(),
    'mode' => $mode ?? ($printable ? 'screen' : 'pdf'),
])

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Invoices\RenderCreditNoteDocument;
use App\Http\Resources\Api\V1\Admin\AdminCreditNoteResource;
use App\Models\CreditNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class CreditNotesController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
        ]);

        $query = CreditNote::query()->with('items');
        foreach (['customer_id', 'invoice_id', 'order_id'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->where($column, (int) $filters[$column]);
            }
        }

        return AdminCreditNoteResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['number', 'customer_name', 'customer_email'],
            ['id', 'number', 'issued_at', 'total_amount', 'created_at'],
        ));
    }

    public function show(CreditNote $creditNote): AdminCreditNoteResource
    {
        return new AdminCreditNoteResource($creditNote->load('items'));
    }

    public function pdf(CreditNote $creditNote, RenderCreditNoteDocument $documents): Response
    {
        return $documents->download($creditNote);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Invoices\RenderDebitNoteDocument;
use App\Http\Resources\Api\V1\Admin\AdminDebitNoteResource;
use App\Models\DebitNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class DebitNotesController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
        ]);

        $query = DebitNote::query()->with('items');
        foreach (['customer_id', 'invoice_id', 'order_id'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->where($column, (int) $filters[$column]);
            }
        }

        return AdminDebitNoteResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['number', 'customer_name', 'customer_email'],
            ['id', 'number', 'issued_at', 'total_amount', 'created_at'],
        ));
    }

    public function show(DebitNote $debitNote): AdminDebitNoteResource
    {
        return new AdminDebitNoteResource($debitNote->load('items'));
    }

    public function pdf(DebitNote $debitNote, RenderDebitNoteDocument $documents): Response
    {
        return $documents->download($debitNote);
    }
}

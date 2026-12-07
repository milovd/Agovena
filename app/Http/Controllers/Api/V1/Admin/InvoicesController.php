<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Invoices\DeleteInvoice;
use App\Agovena\Invoices\RenderInvoiceDocument;
use App\Agovena\Invoices\UpdateInvoice;
use App\Agovena\Invoices\VoidInvoice;
use App\Enums\InvoiceStatus;
use App\Http\Requests\Api\V1\Admin\UpdateInvoiceRequest;
use App\Http\Resources\Api\V1\Admin\AdminInvoiceResource;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class InvoicesController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'customer_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
            'issued_from' => ['nullable', 'date'],
            'issued_to' => ['nullable', 'date'],
        ]);

        $query = Invoice::query()->with(['items', 'creditNotes', 'order']);
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }
        if (filled($filters['order_id'] ?? null)) {
            $query->where('order_id', (int) $filters['order_id']);
        }
        if (filled($filters['issued_from'] ?? null)) {
            $query->whereDate('issued_at', '>=', $filters['issued_from']);
        }
        if (filled($filters['issued_to'] ?? null)) {
            $query->whereDate('issued_at', '<=', $filters['issued_to']);
        }

        return AdminInvoiceResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['number', 'customer_name', 'customer_email'],
            ['id', 'number', 'status', 'issued_at', 'total_amount', 'created_at'],
        ));
    }

    public function show(Invoice $invoice): AdminInvoiceResource
    {
        return new AdminInvoiceResource($invoice->load(['items', 'creditNotes', 'order']));
    }

    public function pdf(Invoice $invoice, RenderInvoiceDocument $documents): Response
    {
        return $documents->download($invoice);
    }

    public function void(Request $request, Invoice $invoice, VoidInvoice $action): AdminInvoiceResource
    {
        $invoice = $action->handle($invoice, $this->staff($request));

        return new AdminInvoiceResource($invoice->load(['items', 'creditNotes', 'order']));
    }

    /** Admin invoice editor fields only; UpdateInvoice writes the invoice.updated audit entry. */
    public function update(UpdateInvoiceRequest $request, Invoice $invoice, UpdateInvoice $update): AdminInvoiceResource
    {
        $invoice = $update->handle($invoice, $request->invoiceAttributes());

        return new AdminInvoiceResource($invoice->load(['items', 'creditNotes', 'order']));
    }

    public function destroy(Request $request, Invoice $invoice, DeleteInvoice $delete): JsonResponse
    {
        $delete->handle($invoice, $this->staff($request));

        return response()->json(['ok' => true]);
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}

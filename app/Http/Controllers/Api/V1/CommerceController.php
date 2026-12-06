<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Agovena\Invoices\RenderCreditNoteDocument;
use App\Agovena\Invoices\RenderInvoiceDocument;
use App\Agovena\Support\CreateTicket;
use App\Agovena\Support\ReplyToTicket;
use App\Enums\TicketPriority;
use App\Http\Resources\Api\V1\CreditNoteResource;
use App\Http\Resources\Api\V1\InvoiceResource;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\SupportTicketResource;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class CommerceController
{
    public function orders(): AnonymousResourceCollection
    {
        $customer = authenticated_customer();

        return OrderResource::collection(
            $customer->orders()->with(['items', 'payment', 'invoices', 'creditNotes'])->latest('id')->paginate(20),
        );
    }

    public function order(Order $order): OrderResource
    {
        $this->assertOwnedOrder($order);

        return new OrderResource($order->load(['items', 'payment.refunds', 'invoices', 'creditNotes']));
    }

    public function invoices(): AnonymousResourceCollection
    {
        $customer = authenticated_customer();

        return InvoiceResource::collection(
            $customer->invoices()->with(['items', 'creditNotes'])->latest('id')->paginate(20),
        );
    }

    public function invoice(Invoice $invoice): InvoiceResource
    {
        abort_unless((int) $invoice->customer_id === (int) authenticated_customer()->id, 404);

        return new InvoiceResource($invoice->load(['items', 'creditNotes']));
    }

    public function creditNotes(): AnonymousResourceCollection
    {
        $customer = authenticated_customer();

        return CreditNoteResource::collection(
            $customer->creditNotes()->with('items')->latest('id')->paginate(20),
        );
    }

    public function creditNote(CreditNote $creditNote): CreditNoteResource
    {
        abort_unless((int) $creditNote->customer_id === (int) authenticated_customer()->id, 404);

        return new CreditNoteResource($creditNote->load('items'));
    }

    public function tickets(): AnonymousResourceCollection
    {
        $customer = authenticated_customer();

        return SupportTicketResource::collection(
            $customer->tickets()->latest('id')->paginate(20),
        );
    }

    public function ticket(Ticket $ticket): SupportTicketResource
    {
        abort_unless((int) $ticket->customer_id === (int) authenticated_customer()->id, 404);

        return new SupportTicketResource($ticket->load([
            'messages' => fn ($query) => $query->where('is_internal', false)->oldest(),
        ]));
    }

    public function createTicket(Request $request, CreateTicket $create): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'order_id' => ['nullable', 'integer'],
        ]);

        $ticket = $create->handle(
            authenticated_customer(),
            $data['subject'],
            $data['body'],
            TicketPriority::from((string) ($data['priority'] ?? TicketPriority::Normal->value)),
            orderId: isset($data['order_id']) ? (int) $data['order_id'] : null,
        );

        return (new SupportTicketResource($ticket->load([
            'messages' => fn ($query) => $query->where('is_internal', false)->oldest(),
        ])))->response()->setStatusCode(201);
    }

    public function replyToTicket(Request $request, Ticket $ticket, ReplyToTicket $reply): JsonResponse
    {
        abort_unless((int) $ticket->customer_id === (int) authenticated_customer()->id, 404);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
        ]);

        $reply->byCustomer($ticket, authenticated_customer(), $data['body']);

        return (new SupportTicketResource($ticket->refresh()->load([
            'messages' => fn ($query) => $query->where('is_internal', false)->oldest(),
        ])))->response()->setStatusCode(201);
    }

    public function invoicePdf(Invoice $invoice, RenderInvoiceDocument $documents): Response
    {
        abort_unless((int) $invoice->customer_id === (int) authenticated_customer()->id, 404);

        return $documents->download($invoice);
    }

    public function creditNotePdf(CreditNote $creditNote, RenderCreditNoteDocument $documents): Response
    {
        abort_unless((int) $creditNote->customer_id === (int) authenticated_customer()->id, 404);

        return $documents->download($creditNote);
    }

    private function assertOwnedOrder(Order $order): void
    {
        abort_unless((int) $order->customer_id === (int) authenticated_customer()->id, 404);
    }
}

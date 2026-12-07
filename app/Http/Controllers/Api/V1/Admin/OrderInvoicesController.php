<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Invoices\IssueInvoiceFromOrder;
use App\Agovena\Invoices\LinkInvoiceToOrder;
use App\Agovena\Invoices\UnlinkInvoiceFromOrder;
use App\Agovena\Orders\ReissueOrderInvoice;
use App\Http\Requests\Api\V1\Admin\LinkInvoiceRequest;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Resources\Api\V1\Admin\AdminInvoiceResource;
use App\Http\Resources\Api\V1\Admin\AdminOrderResource;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Invoice operations seen from the order: issue, reissue, link and unlink. Each
 * call goes through the same Core action as the Admin order page.
 */
final class OrderInvoicesController
{
    private const ORDER_RELATIONS = ['items', 'payment.refunds', 'invoices', 'creditNotes'];

    private const INVOICE_RELATIONS = ['items', 'creditNotes', 'order'];

    public function issue(Order $order, IssueInvoiceFromOrder $issue): JsonResponse
    {
        $existed = Invoice::query()->where('order_id', $order->id)->exists();
        $invoice = $issue->handle($order);

        return (new AdminInvoiceResource($invoice->load(self::INVOICE_RELATIONS)))
            ->response()
            ->setStatusCode($existed ? 200 : 201);
    }

    public function reissue(ReasonRequest $request, Order $order, ReissueOrderInvoice $reissue): JsonResponse
    {
        $invoice = $reissue->handle($order, $this->staff($request), (string) $request->validated('reason'));
        if ($invoice === null) {
            throw ValidationException::withMessages(['invoice' => __('api.admin.no_open_invoice')]);
        }

        return (new AdminInvoiceResource($invoice->load(self::INVOICE_RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function link(LinkInvoiceRequest $request, Order $order, LinkInvoiceToOrder $link): AdminOrderResource
    {
        $invoice = Invoice::query()->findOrFail((int) $request->validated('invoice_id'));
        $link->handle($invoice, $order, $this->staff($request));

        return new AdminOrderResource($order->refresh()->load(self::ORDER_RELATIONS));
    }

    public function unlink(Request $request, Order $order, Invoice $invoice, UnlinkInvoiceFromOrder $unlink): AdminOrderResource
    {
        abort_unless((int) $invoice->order_id === (int) $order->id, 404);
        $unlink->handle($invoice, $this->staff($request));

        return new AdminOrderResource($order->refresh()->load(self::ORDER_RELATIONS));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Agovena\Api\AdminListQuery;
use App\Agovena\Audit\AuditLogger;
use App\Agovena\Support\ReplyToTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Requests\Api\V1\Admin\TicketReplyRequest;
use App\Http\Requests\Api\V1\Admin\UpdateTicketRequest;
use App\Http\Resources\Api\V1\Admin\AdminTicketResource;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class SupportTicketsController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'customer_id' => ['nullable', 'integer'],
            'assigned_staff_user_id' => ['nullable', 'integer'],
            'unassigned' => ['nullable', 'boolean'],
        ]);

        $query = Ticket::query();
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['priority'] ?? null)) {
            $query->where('priority', $filters['priority']);
        }
        if (filled($filters['customer_id'] ?? null)) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }
        if (filled($filters['assigned_staff_user_id'] ?? null)) {
            $query->where('staff_user_id', (int) $filters['assigned_staff_user_id']);
        }
        if (($filters['unassigned'] ?? false) === true || ($filters['unassigned'] ?? null) === '1') {
            $query->whereNull('staff_user_id');
        }

        return AdminTicketResource::collection(AdminListQuery::paginate(
            $request,
            $query,
            ['number', 'subject'],
            ['id', 'number', 'status', 'priority', 'last_reply_at', 'created_at'],
            '-last_reply_at',
        ));
    }

    public function show(Ticket $ticket): AdminTicketResource
    {
        return new AdminTicketResource($ticket->load('messages'));
    }

    public function reply(TicketReplyRequest $request, Ticket $ticket, ReplyToTicket $reply): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $reply->byStaff(
            $ticket,
            $user,
            (string) $request->validated('body'),
            (bool) $request->validated('is_internal', false),
        );

        return (new AdminTicketResource($ticket->refresh()->load('messages')))->response()->setStatusCode(201);
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket, AuditLogger $audit): AdminTicketResource
    {
        $data = $request->validated();
        $before = ['status' => $ticket->status->value, 'priority' => $ticket->priority->value, 'staff_user_id' => $ticket->staff_user_id];

        $updates = [];
        if (array_key_exists('status', $data)) {
            $updates['status'] = $data['status'];
        }
        if (array_key_exists('priority', $data)) {
            $updates['priority'] = $data['priority'];
        }
        if (array_key_exists('assigned_staff_user_id', $data)) {
            $updates['staff_user_id'] = $data['assigned_staff_user_id'];
        }
        if ($updates !== []) {
            $ticket->update($updates);
            $ticket->refresh();
            $audit->logChange('ticket.updated', $ticket, $before, [
                'status' => $ticket->status->value,
                'priority' => $ticket->priority->value,
                'staff_user_id' => $ticket->staff_user_id,
            ], ['source' => 'api']);
        }

        return new AdminTicketResource($ticket->load('messages'));
    }
}

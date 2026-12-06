<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ticket
 */
final class AdminTicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Ticket $ticket */
        $ticket = $this->resource;

        $payload = [
            'id' => $ticket->id,
            'number' => $ticket->number,
            'subject' => $ticket->subject,
            'status' => $ticket->status->value,
            'priority' => $ticket->priority->value,
            'department' => $ticket->department,
            'customer_id' => $ticket->customer_id,
            'order_id' => $ticket->order_id,
            'assigned_staff_user_id' => $ticket->staff_user_id,
            'last_reply_at' => $ticket->last_reply_at?->toIso8601String(),
            'created_at' => $ticket->created_at?->toIso8601String(),
            'updated_at' => $ticket->updated_at?->toIso8601String(),
        ];

        if ($ticket->relationLoaded('messages')) {
            $payload['messages'] = $ticket->messages->map(static fn ($message): array => [
                'id' => $message->id,
                'author_type' => $message->author_type,
                'author_id' => $message->author_id,
                'body' => $message->body,
                'is_internal' => (bool) $message->is_internal,
                'created_at' => $message->created_at?->toIso8601String(),
            ])->values()->all();
        }

        return $payload;
    }
}

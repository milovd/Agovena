<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ticket
 */
final class SupportTicketResource extends JsonResource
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
            'last_reply_at' => $ticket->last_reply_at?->toIso8601String(),
            'created_at' => $ticket->created_at?->toIso8601String(),
        ];

        if ($ticket->relationLoaded('messages')) {
            $payload['messages'] = $ticket->messages
                ->where('is_internal', false)
                ->values()
                ->map(static fn ($message): array => [
                    'id' => $message->id,
                    'author_type' => $message->author_type,
                    'body' => $message->body,
                    'created_at' => $message->created_at?->toIso8601String(),
                ])->all();
        }

        return $payload;
    }
}

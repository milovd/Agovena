<?php

declare(strict_types=1);

namespace App\Agovena\Imports\Platform\Writers;

use App\Agovena\Imports\Platform\ImportConflict;
use App\Agovena\Imports\Platform\WriteContext;
use App\Agovena\Imports\Platform\WrittenRecord;
use App\Agovena\Imports\Sources\SourceRecord;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketMessage;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Tickets keep their conversation. A message by the ticket's customer stays a customer
 * message; any other author was staff at the source and becomes a staff message without an
 * Agovena author (author id 0), because source staff accounts are never imported. No
 * notifications are sent.
 */
final class TicketWriter implements RecordWriter
{
    public function entity(): string
    {
        return 'ticket';
    }

    public function write(SourceRecord $record, WriteContext $context): WrittenRecord
    {
        $data = $record->data;
        $number = RecordValues::string($data, 'number', 'Ticket number', 64);
        if (Ticket::query()->where('number', $number)->exists()) {
            throw new ImportConflict('ticket_number', 'A ticket with this number already exists.');
        }
        $customer = $context->references->customer($data['customer'] ?? null);
        $order = $context->references->optionalOrder($data['order'] ?? null);
        $related = $context->references->filled($data['service'] ?? null)
            ? $context->references->find('service', $data['service'])
            : ($context->references->filled($data['domain'] ?? null) ? $context->references->find('domain', $data['domain']) : null);
        $createdAt = RecordValues::date($data, 'created_at', 'Ticket date');

        $messages = [];
        foreach (RecordValues::list($data, 'messages', 'Ticket messages') as $message) {
            $body = RecordValues::optionalString($message, 'body', 65535);
            if ($body === null) {
                continue;
            }
            $messages[] = [
                'staff' => ($message['author'] ?? 'customer') === 'staff',
                'body' => $body,
                'created_at' => RecordValues::date($message, 'created_at', 'Ticket message date') ?? $createdAt,
            ];
        }
        $lastReply = $messages === [] ? $createdAt : end($messages)['created_at'];

        $ticket = Ticket::query()->create([
            'number' => $number,
            'customer_id' => $customer->id,
            'subject' => RecordValues::string($data, 'subject', 'Ticket subject'),
            'status' => TicketStatus::tryFrom((string) ($data['status'] ?? '')) ?? TicketStatus::Open,
            'priority' => TicketPriority::tryFrom((string) ($data['priority'] ?? '')) ?? TicketPriority::Normal,
            'department' => RecordValues::optionalString($data, 'department'),
            'order_id' => $order?->id,
            'related_type' => $related[0] ?? null,
            'related_id' => $related[1] ?? null,
            'last_reply_at' => $lastReply,
        ]);
        if ($createdAt !== null) {
            $ticket->forceFill(['created_at' => $createdAt])->saveQuietly();
        }

        foreach ($messages as $message) {
            $row = new TicketMessage([
                'author_type' => $message['staff'] ? 'staff' : 'customer',
                'author_id' => $message['staff'] ? 0 : $customer->id,
                'body' => $message['body'],
                'is_internal' => false,
            ]);
            if ($message['created_at'] instanceof CarbonInterface) {
                $row->created_at = $message['created_at'];
                $row->updated_at = $message['created_at'];
            }
            $ticket->messages()->save($row);
        }

        return new WrittenRecord(Ticket::class, (int) $ticket->id);
    }

    public function rollback(string $modelType, int $modelId, DateTimeInterface $importedAt): void
    {
        $ticket = Ticket::query()->find($modelId);
        if ($ticket === null) {
            return;
        }
        if (! RecordValues::unchangedSince($ticket, $importedAt)
            || $ticket->messages()->where('updated_at', '>', $importedAt)->exists()
            || $ticket->messages()->whereHas('attachments')->exists()) {
            RecordValues::refuse('Ticket '.$ticket->number);
        }
        $ticket->messages()->delete();
        $ticket->delete();
    }
}

<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A support ticket was closed, by staff in Admin or through the API.
 */
final class TicketClosed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Ticket $ticket) {}
}

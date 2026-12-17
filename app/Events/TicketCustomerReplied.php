<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The customer replied to a support ticket.
 */
final class TicketCustomerReplied
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Ticket $ticket) {}
}

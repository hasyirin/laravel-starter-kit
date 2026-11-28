<?php

declare(strict_types=1);

namespace Tests\Fixtures\Support;

use Tests\Fixtures\States\Ticket\TicketState;

class TicketBadge
{
    public function color(TicketState $state): string
    {
        return $state->color();
    }

    public function label(TicketState $state): string
    {
        return $state->label();
    }
}

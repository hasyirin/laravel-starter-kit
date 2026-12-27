<?php

declare(strict_types=1);

namespace Tests\Fixtures\Policies;

use App\Domain\Shared\Common\Contracts\Policies\HasStepAccess;
use App\Domain\Shared\Common\Support\StepAccess;
use Tests\Fixtures\Models\Ticket;

class StepAccessTicketPolicy extends TicketPolicy implements HasStepAccess
{
    protected static ?string $model = Ticket::class;

    public function stepAccess(): array
    {
        return [
            'in-review' => [StepAccess::owner(), StepAccess::permission('returned')],
            'returned' => StepAccess::holder('approve'),
            'approve' => StepAccess::system(),
        ];
    }
}

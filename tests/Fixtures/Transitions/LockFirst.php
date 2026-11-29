<?php

declare(strict_types=1);

namespace Tests\Fixtures\Transitions;

use App\Domain\Shared\Common\Transitions\Transition;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\Ticket;

/**
 * @extends Transition<Ticket>
 */
class LockFirst extends Transition
{
    /**
     * @var list<string>
     */
    public static array $log = [];

    protected function lock(): void
    {
        self::$log[] = 'lock at level '.DB::transactionLevel();
    }
}

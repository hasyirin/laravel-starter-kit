<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Contracts\Policies;

use App\Domain\Shared\Common\Support\StepAccess;

/**
 * The docs call this method to show who can do each step. A step that it does not list keeps the permission of its own name.
 * It gives no access: transition() in the policy makes the checks.
 */
interface HasStepAccess
{
    /**
     * @return array<string, StepAccess|list<StepAccess>>
     */
    public function stepAccess(): array;
}

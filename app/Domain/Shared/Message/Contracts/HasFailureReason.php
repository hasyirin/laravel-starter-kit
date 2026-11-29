<?php

declare(strict_types=1);

namespace App\Domain\Shared\Message\Contracts;

use App\Domain\Shared\Message\Enums\MessageFailureReason;

interface HasFailureReason
{
    public function failureReason(): MessageFailureReason;
}

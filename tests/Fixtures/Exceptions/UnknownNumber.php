<?php

declare(strict_types=1);

namespace Tests\Fixtures\Exceptions;

use App\Domain\Shared\Message\Contracts\HasFailureReason;
use App\Domain\Shared\Message\Enums\MessageFailureReason;
use RuntimeException;

class UnknownNumber extends RuntimeException implements HasFailureReason
{
    public function failureReason(): MessageFailureReason
    {
        return MessageFailureReason::InvalidRecipient;
    }
}

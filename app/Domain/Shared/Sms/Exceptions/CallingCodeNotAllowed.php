<?php

declare(strict_types=1);

namespace App\Domain\Shared\Sms\Exceptions;

use App\Domain\Shared\Message\Contracts\HasFailureReason;
use App\Domain\Shared\Message\Enums\MessageFailureReason;
use LogicException;

class CallingCodeNotAllowed extends LogicException implements HasFailureReason
{
    public function __construct(string $message = 'The app sends SMS only to the calling codes in system.sms.calling_codes.')
    {
        parent::__construct($message);
    }

    public function failureReason(): MessageFailureReason
    {
        return MessageFailureReason::CallingCodeNotAllowed;
    }
}

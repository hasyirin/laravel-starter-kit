<?php

declare(strict_types=1);

namespace App\Domain\Shared\Sms\Exceptions;

use App\Domain\Shared\Message\Contracts\HasFailureReason;
use App\Domain\Shared\Message\Enums\MessageFailureReason;
use LogicException;

class SmsContentProhibited extends LogicException implements HasFailureReason
{
    public function __construct(string $kind)
    {
        parent::__construct("The SMS has content that mobile carriers in Malaysia block: a {$kind}.");
    }

    public function failureReason(): MessageFailureReason
    {
        return MessageFailureReason::ProhibitedContent;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Message\Support;

use App\Domain\Shared\Message\Enums\MessageFailureReason;
use Carbon\CarbonImmutable;

final readonly class DeliveryReport
{
    public function __construct(
        public string $channel,
        public string $providerId,
        public bool $delivered,
        public ?CarbonImmutable $reportedAt = null,
        public ?string $description = null,
        public ?string $carrier = null,
        public ?MessageFailureReason $reason = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

enum Urgency: int
{
    case Low = 1;
    case High = 2;

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Can wait',
            self::High => 'Urgent',
        };
    }
}

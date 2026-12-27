<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Support;

use App\Domain\Shared\Common\Enums\StepAccessKind;

final readonly class StepAccess
{
    private function __construct(public StepAccessKind $kind, public ?string $ability = null) {}

    public static function permission(string $ability): self
    {
        return new self(StepAccessKind::Permission, $ability);
    }

    public static function holder(string $ability): self
    {
        return new self(StepAccessKind::Holder, $ability);
    }

    public static function owner(): self
    {
        return new self(StepAccessKind::Owner);
    }

    public static function system(): self
    {
        return new self(StepAccessKind::System);
    }
}

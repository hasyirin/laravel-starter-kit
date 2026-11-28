<?php

declare(strict_types=1);

namespace App\Domain\User\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithColor;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\Shared\Common\Contracts\Enums\HasColor;
use App\Domain\Shared\Common\Contracts\Enums\HasLabel;

enum UserStatus: string implements HasColor, HasLabel
{
    use EnumExtension, InteractsWithColor, InteractsWithLabel;

    case Active = 'active';
    case Deactivated = 'deactivated';

    public function label(): string
    {
        return (string) __("user/users.statuses.$this->value");
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'green',
            self::Deactivated => 'red',
        };
    }
}

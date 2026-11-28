<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithColor;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\User\Contracts\Enums\IsSignInResult;

enum SsoSignInResult: string implements IsSignInResult
{
    use EnumExtension, InteractsWithColor, InteractsWithLabel;

    case TwoFactorRequired = 'two_factor_required';

    public function label(): string
    {
        return 'Two-factor authentication required';
    }

    public function color(): string
    {
        return match ($this) {
            self::TwoFactorRequired => 'amber',
        };
    }
}

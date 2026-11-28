<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\User\Contracts\Enums\IsSignInMethod;

enum ClashingSignInMethod: string implements IsSignInMethod
{
    use EnumExtension, InteractsWithLabel;

    case Password = 'password';

    public static function fromRoute(?string $routeName): ?self
    {
        return null;
    }
}

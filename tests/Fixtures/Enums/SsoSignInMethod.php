<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
use App\Domain\User\Contracts\Enums\IsSignInMethod;

enum SsoSignInMethod: string implements IsSignInMethod
{
    use EnumExtension, InteractsWithLabel;

    case Sso = 'sso';

    public function label(): string
    {
        return 'Identity provider';
    }

    public static function fromRoute(?string $routeName): ?self
    {
        return match ($routeName) {
            'sso.callback' => self::Sso,
            default => null,
        };
    }
}

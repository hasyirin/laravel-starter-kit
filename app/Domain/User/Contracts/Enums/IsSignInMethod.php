<?php

declare(strict_types=1);

namespace App\Domain\User\Contracts\Enums;

use App\Domain\Shared\Common\Contracts\Enums\HasLabel;
use BackedEnum;

interface IsSignInMethod extends BackedEnum, HasLabel
{
    public static function fromRoute(?string $routeName): ?self;
}

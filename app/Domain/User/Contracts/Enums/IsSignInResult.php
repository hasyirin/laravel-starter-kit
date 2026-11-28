<?php

declare(strict_types=1);

namespace App\Domain\User\Contracts\Enums;

use App\Domain\Shared\Common\Contracts\Enums\HasColor;
use App\Domain\Shared\Common\Contracts\Enums\HasLabel;
use BackedEnum;

interface IsSignInResult extends BackedEnum, HasColor, HasLabel {}

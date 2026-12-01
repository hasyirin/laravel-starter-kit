<?php

declare(strict_types=1);

namespace App\Domain\User\Contracts\Enums;

use App\Domain\User\Models\User;
use BackedEnum;

interface IsConfirmationMethod extends BackedEnum
{
    public function available(User $person): bool;

    public function view(): string;

    public function redirectUrl(): ?string;
}

<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Models\User;

enum ClashingConfirmationMethod: string implements IsConfirmationMethod
{
    case Password = 'password';

    public function available(User $person): bool
    {
        return true;
    }

    public function view(): string
    {
        return 'tests::confirmation-methods.sso';
    }

    public function redirectUrl(): ?string
    {
        return null;
    }
}

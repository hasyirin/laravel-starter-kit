<?php

declare(strict_types=1);

namespace App\Domain\User\Enums;

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;

enum ConfirmationMethod: string implements IsConfirmationMethod
{
    case Passkey = 'passkey';
    case Password = 'password';

    public function available(User $person): bool
    {
        return match ($this) {
            self::Passkey => Feature::Passkeys->enabled() && ! Impersonation::active() && $person->passkeys()->exists(),
            self::Password => filled($person->password),
        };
    }

    public function view(): string
    {
        return match ($this) {
            self::Passkey => 'livewire.auth.partials.confirm-identity.passkey',
            self::Password => 'livewire.auth.partials.confirm-identity.password',
        };
    }

    public function redirectUrl(): ?string
    {
        return match ($this) {
            self::Passkey, self::Password => null,
        };
    }
}

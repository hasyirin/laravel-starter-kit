<?php

declare(strict_types=1);

namespace App\Domain\User\Enums;

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\Impersonation;

enum ConfirmationMethod: string implements IsConfirmationMethod
{
    case Password = 'password';
    case TwoFactor = 'two_factor';
    case Passkey = 'passkey';

    public function available(User $person): bool
    {
        return match ($this) {
            self::Password => filled($person->password) && ! ConfirmationMethods::passwordHidden($person),
            self::TwoFactor => Feature::TwoFactorAuthentication->enabled() && $person->hasEnabledTwoFactorAuthentication(),
            self::Passkey => Feature::Passkeys->enabled() && ! Impersonation::active() && $person->passkeys()->exists(),
        };
    }

    public function view(): string
    {
        return match ($this) {
            self::Password => 'livewire.auth.partials.confirm-identity.password',
            self::TwoFactor => 'livewire.auth.partials.confirm-identity.two-factor',
            self::Passkey => 'livewire.auth.partials.confirm-identity.passkey',
        };
    }

    public function redirectUrl(): ?string
    {
        return match ($this) {
            self::Password, self::TwoFactor, self::Passkey => null,
        };
    }
}

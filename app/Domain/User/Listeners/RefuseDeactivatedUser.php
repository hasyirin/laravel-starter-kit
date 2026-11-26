<?php

declare(strict_types=1);

namespace App\Domain\User\Listeners;

use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\User;
use App\Domain\User\Support\SignInRefusal;
use Illuminate\Auth\Events\Validated;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

class RefuseDeactivatedUser
{
    /**
     * @throws ValidationException
     */
    public function handle(Validated|TwoFactorAuthenticationChallenged|ValidTwoFactorAuthenticationCodeProvided $event): void
    {
        if ($event instanceof Validated && $event->guard !== config()->string('fortify.guard')) {
            return;
        }

        if (! $event->user instanceof User || $event->user->status !== UserStatus::Deactivated) {
            return;
        }

        SignInRefusal::notActive($event->user, SignInMethod::Password, twoFactor: $event instanceof ValidTwoFactorAuthenticationCodeProvided);
    }
}

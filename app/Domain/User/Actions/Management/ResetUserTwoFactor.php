<?php

declare(strict_types=1);

namespace App\Domain\User\Actions\Management;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\TwoFactorWasReset;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

class ResetUserTwoFactor
{
    use Actionable;

    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $user): bool
    {
        throw_if($actor->is($user) || $user->is(Impersonation::personAtBrowser()), AuthorizationException::class);
        throw_if($user->trashed(), AuthorizationException::class);

        $bypassPermission = config()->string('system.permissions.bypass-authorization');

        throw_if($user->checkPermissionTo($bypassPermission) && ! $actor->checkPermissionTo($bypassPermission), AuthorizationException::class);

        if (! Feature::TwoFactorAuthentication->enabled() || ! $user->hasEnabledTwoFactorAuthentication()) {
            return false;
        }

        resolve(DisableTwoFactorAuthentication::class)($user);

        $user->notify(new TwoFactorWasReset);

        return true;
    }
}

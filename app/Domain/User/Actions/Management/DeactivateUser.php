<?php

declare(strict_types=1);

namespace App\Domain\User\Actions\Management;

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\User\Actions\Session\EndAllSessions;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;

class DeactivateUser
{
    use Actionable;

    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $user, string $reason): void
    {
        throw_if(Impersonation::targetsSelf($actor, $user), AuthorizationException::class);

        $bypassPermission = config()->string('system.permissions.bypass-authorization');

        throw_if($user->checkPermissionTo($bypassPermission) && ! $actor->checkPermissionTo($bypassPermission), AuthorizationException::class);

        $user->getConnection()->transaction(function () use ($actor, $user, $reason): void {
            $user->newQueryWithoutRelationships()->whereKey($user->getKey())->lockForUpdate()->first();
            $user->refresh();

            if ($user->deactivated_at !== null) {
                return;
            }

            $user->forceFill([
                'deactivated_at' => $user->freshTimestamp(),
                'deactivation_reason' => $reason,
            ])->save();

            $user->act(Act::Deactivate, $actor, $user->deactivated_at);

            EndAllSessions::make()->execute($user, endedBy: Impersonation::personAtBrowser(), includeImpersonated: true);
        });
    }
}

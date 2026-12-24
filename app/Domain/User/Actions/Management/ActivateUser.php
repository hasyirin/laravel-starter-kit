<?php

declare(strict_types=1);

namespace App\Domain\User\Actions\Management;

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;

class ActivateUser
{
    use Actionable;

    /**
     * @throws AuthorizationException
     */
    public function execute(User $actor, User $user): void
    {
        throw_if(Impersonation::targetsSelf($actor, $user), AuthorizationException::class);

        $bypassPermission = config()->string('system.permissions.bypass-authorization');

        throw_if($user->checkPermissionTo($bypassPermission) && ! $actor->checkPermissionTo($bypassPermission), AuthorizationException::class);

        $user->getConnection()->transaction(function () use ($user): void {
            $user->newQueryWithoutRelationships()->whereKey($user->getKey())->lockForUpdate()->first();
            $user->refresh();

            if ($user->deactivated_at === null) {
                return;
            }

            $user->forceFill([
                'deactivated_at' => null,
                'deactivation_reason' => null,
            ])->save();

            $user->action(Act::Deactivate)?->delete();
            $user->unsetRelation('actions');
        });
    }
}

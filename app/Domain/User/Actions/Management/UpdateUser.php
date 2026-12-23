<?php

declare(strict_types=1);

namespace App\Domain\User\Actions\Management;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\User\Actions\Session\EndAllSessions;
use App\Domain\User\Models\User;
use App\Domain\User\Models\UserSession;
use App\Domain\User\Support\Impersonation;
use App\Domain\User\Support\Placement;
use Illuminate\Auth\Access\AuthorizationException;
use SensitiveParameter;

class UpdateUser
{
    use Actionable;

    /**
     * @param  array<int, string>|null  $roles
     * @param  array<int, string>|null  $permissions
     *
     * @throws AuthorizationException
     */
    public function execute(
        User $actor,
        User $user,
        string $name,
        string $email,
        #[SensitiveParameter] ?string $phone,
        #[SensitiveParameter] ?string $password,
        Placement $placement,
        ?array $roles = null,
        ?array $permissions = null,
    ): void {
        $emailChanged = $user->getConnection()->transaction(function () use ($actor, $user, $name, $email, $phone, $password, $placement, $roles, $permissions): bool {
            $user->newQueryWithoutRelationships()->whereKey($user->getKey())->lockForUpdate()->first();
            $user->refresh();

            $user->fill(['name' => $name, 'email' => $email, 'phone' => $phone]);

            $emailChanged = $user->isDirty('email');

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            if ($user->isDirty('phone')) {
                $user->phone_verified_at = null;
            }

            if ($password !== null) {
                $user->password = $password;
            }

            $user->save();

            ChangeUserProfile::make()->execute(
                actor: $actor,
                user: $user,
                placement: $placement,
                roles: $roles,
                permissions: $permissions,
            );

            if ($password !== null) {
                EndAllSessions::make()->execute($user, endedBy: Impersonation::personAtBrowser(), except: UserSession::current());
            }

            return $emailChanged;
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        // The actor can be the signed-in user. After the response, AuthenticateSession stores the password hash of that instance.
        if ($actor->is($user) && $actor !== $user) {
            $user->getConnection()->afterCommit(fn () => $actor->refresh());
        }
    }
}

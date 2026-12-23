<?php

declare(strict_types=1);

namespace App\Domain\User\Actions\Settings;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\User\Models\User;
use SensitiveParameter;

class UpdateUserInformation
{
    use Actionable;

    public function execute(User $user, string $name, string $email, #[SensitiveParameter] ?string $phone): bool
    {
        return $user->getConnection()->transaction(function () use ($user, $name, $email, $phone): bool {
            $user->newQueryWithoutRelationships()->whereKey($user->getKey())->lockForUpdate()->first();
            $user->refresh();

            $user->fill([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
            ]);

            $emailChanged = $user->isDirty('email');

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            if ($user->isDirty('phone')) {
                $user->phone_verified_at = null;
            }

            $user->save();

            return $emailChanged;
        });
    }
}

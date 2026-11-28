<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\User\Actions\SignInLog\RecordSignInEntry;
use App\Domain\User\Enums\SignInEvent;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\SignInResult;
use App\Domain\User\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

class SignInRefusal
{
    /**
     * @throws ValidationException
     */
    public static function notActive(User $user, SignInMethod $method, bool $twoFactor = false): never
    {
        RecordSignInEntry::make()->execute(SignInEvent::FailedSignIn, SignInResult::AccountNotActive, $user, $method, $twoFactor);

        session()->forget(['login.id', 'login.remember']);

        $field = match ($method) {
            SignInMethod::Password => Fortify::username(),
            SignInMethod::Passkey => 'credential',
        };

        throw ValidationException::withMessages([$field => __('auth.not_active')])->redirectTo(route('login'));
    }
}

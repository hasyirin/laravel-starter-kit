<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use LogicException;
use SensitiveParameter;

final class IdentityConfirmation
{
    private const string CONFIRMED_AT_KEY = 'auth.password_confirmed_at';

    private const string METHOD_CONFIRMED_AT_KEY = 'auth.identity_confirmed_at';

    private const int WRONG_PASSWORDS = 5;

    private const int WRONG_PASSWORD_SECONDS = 60;

    public static function record(IsConfirmationMethod $method): void
    {
        self::ensureListed($method);

        session()->passwordConfirmed();
        session()->put(self::methodKey($method), now()->unix());
    }

    /**
     * @throws ValidationException
     */
    public static function byPassword(#[SensitiveParameter] string $password): bool
    {
        $person = Impersonation::personAtBrowser();

        if (! $person instanceof User) {
            return false;
        }

        $key = 'identity-confirmation-password:'.$person->id;

        if (RateLimiter::tooManyAttempts($key, self::WRONG_PASSWORDS)) {
            throw ValidationException::withMessages([
                'password' => __('auth/confirm-identity.throttled', ['seconds' => max(1, RateLimiter::availableIn($key))]),
            ]);
        }

        if (! Hash::check($password, $person->password)) {
            RateLimiter::hit($key, self::WRONG_PASSWORD_SECONDS);

            return false;
        }

        RateLimiter::clear($key);
        self::record(ConfirmationMethod::Password);

        return true;
    }

    public static function confirmed(?IsConfirmationMethod $by = null): bool
    {
        if (! $by instanceof IsConfirmationMethod) {
            return self::fresh(session(self::CONFIRMED_AT_KEY));
        }

        self::ensureListed($by);

        return self::fresh(session(self::CONFIRMED_AT_KEY)) && self::fresh(session(self::methodKey($by)));
    }

    public static function confirmedSince(int $time, ?IsConfirmationMethod $by = null): bool
    {
        if (! self::confirmed($by)) {
            return false;
        }

        $confirmedAt = $by instanceof IsConfirmationMethod ? session(self::methodKey($by)) : session(self::CONFIRMED_AT_KEY);

        return is_int($confirmedAt) && $confirmedAt >= $time;
    }

    public static function forget(): void
    {
        session()->forget([self::CONFIRMED_AT_KEY, self::METHOD_CONFIRMED_AT_KEY]);
    }

    private static function ensureListed(IsConfirmationMethod $method): void
    {
        throw_unless(
            ConfirmationMethods::all()->containsStrict($method),
            LogicException::class,
            'A confirmation method must be a case of an enum in system.identity_confirmation.methods.',
        );
    }

    private static function methodKey(IsConfirmationMethod $method): string
    {
        return self::METHOD_CONFIRMED_AT_KEY.'.'.$method->value;
    }

    private static function fresh(mixed $confirmedAt): bool
    {
        return is_int($confirmedAt) && now()->unix() - $confirmedAt <= config()->integer('auth.password_timeout');
    }
}

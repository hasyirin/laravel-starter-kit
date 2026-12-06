<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use LogicException;
use SensitiveParameter;

final class IdentityConfirmation
{
    private const string CONFIRMED_AT_KEY = 'auth.password_confirmed_at';

    private const string METHOD_CONFIRMED_AT_KEY = 'auth.identity_confirmed_at';

    private const int WRONG_ATTEMPTS = 5;

    private const int WRONG_ATTEMPT_SECONDS = 60;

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

        if (! $person instanceof User || ! ConfirmationMethod::Password->available($person)) {
            return false;
        }

        $key = 'identity-confirmation-password:'.$person->id;

        self::ensureNotThrottled($key, 'password', 'auth/confirm-identity.throttled');

        if (! Hash::check($password, $person->password)) {
            RateLimiter::hit($key, self::WRONG_ATTEMPT_SECONDS);

            return false;
        }

        RateLimiter::clear($key);
        self::record(ConfirmationMethod::Password);

        return true;
    }

    /**
     * @throws ValidationException
     */
    public static function byTwoFactorCode(#[SensitiveParameter] string $code): bool
    {
        $person = Impersonation::personAtBrowser();

        if (! $person instanceof User || ! ConfirmationMethod::TwoFactor->available($person) || $person->two_factor_secret === null) {
            return false;
        }

        $key = 'identity-confirmation-two-factor:'.$person->id;

        self::ensureNotThrottled($key, 'code', 'auth/confirm-identity.two_factor.throttled');

        $secret = (string) Fortify::currentEncrypter()->decrypt($person->two_factor_secret);

        if ($code === '' || ! resolve(TwoFactorAuthenticationProvider::class)->verify($secret, $code)) {
            RateLimiter::hit($key, self::WRONG_ATTEMPT_SECONDS);

            return false;
        }

        RateLimiter::clear($key);
        self::record(ConfirmationMethod::TwoFactor);

        return true;
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     */
    public static function confirmed(IsConfirmationMethod|array|null $by = null): bool
    {
        if ($by === null) {
            return self::fresh(session(self::CONFIRMED_AT_KEY));
        }

        $methods = self::methods($by);

        return self::fresh(session(self::CONFIRMED_AT_KEY))
            && $methods->contains(fn (IsConfirmationMethod $method): bool => self::fresh(session(self::methodKey($method))));
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $by
     */
    public static function confirmedSince(int $time, IsConfirmationMethod|array|null $by = null): bool
    {
        if (! self::confirmed($by)) {
            return false;
        }

        if ($by === null) {
            return self::since(session(self::CONFIRMED_AT_KEY), $time);
        }

        return self::methods($by)->contains(function (IsConfirmationMethod $method) use ($time): bool {
            $confirmedAt = session(self::methodKey($method));

            return self::fresh($confirmedAt) && self::since($confirmedAt, $time);
        });
    }

    public static function forget(): void
    {
        session()->forget([self::CONFIRMED_AT_KEY, self::METHOD_CONFIRMED_AT_KEY]);
    }

    /**
     * @throws ValidationException
     */
    private static function ensureNotThrottled(string $key, string $field, string $message): void
    {
        if (! RateLimiter::tooManyAttempts($key, self::WRONG_ATTEMPTS)) {
            return;
        }

        throw ValidationException::withMessages([
            $field => __($message, ['seconds' => max(1, RateLimiter::availableIn($key))]),
        ]);
    }

    private static function ensureListed(IsConfirmationMethod $method): void
    {
        throw_unless(
            ConfirmationMethods::all()->containsStrict($method),
            LogicException::class,
            'A confirmation method must be a case of an enum in system.identity_confirmation.methods.',
        );
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>  $by
     * @return Collection<int, IsConfirmationMethod>
     */
    private static function methods(IsConfirmationMethod|array $by): Collection
    {
        $methods = collect(Arr::wrap($by));

        throw_if($methods->isEmpty(), LogicException::class, 'A list of confirmation methods cannot be empty.');

        $methods->each(fn (IsConfirmationMethod $method) => self::ensureListed($method));

        return $methods;
    }

    private static function methodKey(IsConfirmationMethod $method): string
    {
        return self::METHOD_CONFIRMED_AT_KEY.'.'.$method->value;
    }

    private static function fresh(mixed $confirmedAt): bool
    {
        return is_int($confirmedAt) && now()->unix() - $confirmedAt <= config()->integer('auth.password_timeout');
    }

    private static function since(mixed $confirmedAt, int $time): bool
    {
        return is_int($confirmedAt) && $confirmedAt >= $time;
    }
}

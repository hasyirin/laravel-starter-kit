<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use LogicException;

final class IdentityConfirmation
{
    private const string CONFIRMED_AT_KEY = 'auth.password_confirmed_at';

    private const string METHOD_CONFIRMED_AT_KEY = 'auth.identity_confirmed_at';

    public static function record(IsConfirmationMethod $method): void
    {
        self::ensureListed($method);

        session()->passwordConfirmed();
        session()->put(self::methodKey($method), now()->unix());
    }

    public static function confirmed(?IsConfirmationMethod $by = null): bool
    {
        if (! $by instanceof IsConfirmationMethod) {
            return self::fresh(session(self::CONFIRMED_AT_KEY));
        }

        self::ensureListed($by);

        return self::fresh(session(self::CONFIRMED_AT_KEY)) && self::fresh(session(self::methodKey($by)));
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

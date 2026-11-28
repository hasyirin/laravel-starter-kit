<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\Shared\Common\Support\ConfigEnumCases;
use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class ConfirmationMethods
{
    /**
     * @return Collection<string, IsConfirmationMethod>
     */
    public static function all(): Collection
    {
        $methods = ConfigEnumCases::registered('system.identity_confirmation.methods', IsConfirmationMethod::class);

        $dotted = $methods->first(fn (IsConfirmationMethod $method, string $value): bool => str($value)->contains('.'));

        if ($dotted instanceof IsConfirmationMethod) {
            throw new InvalidArgumentException(sprintf(
                'The confirmation method %s::%s has the value [%s]. A confirmation method value cannot hold a dot, because it is part of a session key.',
                $dotted::class,
                $dotted->name,
                $dotted->value,
            ));
        }

        return $methods;
    }

    public static function tryFind(string $value): ?IsConfirmationMethod
    {
        return self::all()->get($value);
    }

    /**
     * @return Collection<string, IsConfirmationMethod>
     */
    public static function available(?IsConfirmationMethod $only = null): Collection
    {
        $person = Impersonation::personAtBrowser();

        if (! $person instanceof User) {
            return new Collection;
        }

        return self::all()
            ->filter(fn (IsConfirmationMethod $method): bool => ! $only instanceof IsConfirmationMethod || $method === $only)
            ->filter(fn (IsConfirmationMethod $method): bool => $method->available($person));
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\Shared\Common\Support\ConfigEnumCases;
use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

final class ConfirmationMethods
{
    /**
     * @return Collection<string, IsConfirmationMethod>
     */
    public static function all(): Collection
    {
        $methods = ConfigEnumCases::registered('system.identity_confirmation.methods', IsConfirmationMethod::class);

        self::ensureNoValueHolds($methods, '.', 'a dot', 'it is part of a session key');
        self::ensureNoValueHolds($methods, ',', 'a comma', 'the method query of the identity confirmation page splits its values at commas');

        return $methods;
    }

    public static function tryFind(string $value): ?IsConfirmationMethod
    {
        return self::all()->get($value);
    }

    /**
     * @param  array<mixed>  $values
     * @return list<IsConfirmationMethod>
     */
    public static function tryFindMany(array $values): array
    {
        $methods = collect($values)
            ->filter(fn (mixed $value): bool => is_string($value))
            ->map(fn (string $value): ?IsConfirmationMethod => self::tryFind($value))
            ->filter();

        return array_values($methods->all());
    }

    /**
     * @phpstan-assert-if-true list<string> $values
     */
    public static function isValueList(mixed $values): bool
    {
        return is_array($values) && array_is_list($values) && collect($values)->every(fn (mixed $value): bool => is_string($value));
    }

    /**
     * @param  IsConfirmationMethod|list<IsConfirmationMethod>|null  $only
     * @return Collection<string, IsConfirmationMethod>
     */
    public static function available(IsConfirmationMethod|array|null $only = null): Collection
    {
        $person = Impersonation::personAtBrowser();

        throw_if($only === [], LogicException::class, 'A list of confirmation methods cannot be empty.');

        if (! $person instanceof User) {
            return new Collection;
        }

        return self::all()
            ->filter(fn (IsConfirmationMethod $method): bool => $only === null || collect(Arr::wrap($only))->containsStrict($method))
            ->filter(fn (IsConfirmationMethod $method): bool => $method->available($person))
            ->sortBy(fn (IsConfirmationMethod $method): int => $method instanceof ConfirmationMethod ? 0 : 1);
    }

    public static function passwordHidden(User $person): bool
    {
        $listed = self::all();

        return collect(config()->array('system.identity_confirmation.password_unless', []))
            ->map(function (mixed $method) use ($listed): IsConfirmationMethod {
                throw_if(! $method instanceof IsConfirmationMethod || ! $listed->containsStrict($method), LogicException::class, 'system.identity_confirmation.password_unless must list cases of the enums in system.identity_confirmation.methods.');

                throw_if($method === ConfirmationMethod::Password, LogicException::class, 'system.identity_confirmation.password_unless cannot list the password.');

                return $method;
            })
            ->contains(fn (IsConfirmationMethod $method): bool => $method->available($person));
    }

    /**
     * @param  Collection<string, IsConfirmationMethod>  $methods
     */
    private static function ensureNoValueHolds(Collection $methods, string $character, string $name, string $reason): void
    {
        $method = $methods->first(fn (IsConfirmationMethod $method, string $value): bool => str($value)->contains($character));

        if (! $method instanceof IsConfirmationMethod) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'The confirmation method %s::%s has the value [%s]. A confirmation method value cannot hold %s, because %s.',
            $method::class,
            $method->name,
            $method->value,
            $name,
            $reason,
        ));
    }
}

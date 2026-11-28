<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\Shared\Common\Support\ConfigEnumCases;
use App\Domain\User\Contracts\Enums\IsSignInMethod;
use Illuminate\Support\Collection;
use LogicException;

final class SignInMethods
{
    private const string SIGNING_IN_WITH_KEY = 'sign_in_log.signing_in_with';

    /**
     * @return Collection<string, IsSignInMethod>
     */
    public static function all(): Collection
    {
        return ConfigEnumCases::registered('system.sign_in_log.methods', IsSignInMethod::class);
    }

    public static function tryFind(string $value): ?IsSignInMethod
    {
        return self::all()->get($value);
    }

    public static function fromRoute(?string $routeName): ?IsSignInMethod
    {
        return self::all()
            ->map(fn (IsSignInMethod $method): string => $method::class)
            ->unique()
            ->map(fn (string $class): ?IsSignInMethod => $class::fromRoute($routeName))
            ->first(fn (?IsSignInMethod $method): bool => $method instanceof IsSignInMethod);
    }

    public static function signingInWith(IsSignInMethod $method): void
    {
        throw_unless(
            self::all()->containsStrict($method),
            LogicException::class,
            'A sign-in method must be a case of an enum in system.sign_in_log.methods.',
        );

        request()->attributes->set(self::SIGNING_IN_WITH_KEY, $method);
    }

    public static function current(): ?IsSignInMethod
    {
        $method = request()->attributes->get(self::SIGNING_IN_WITH_KEY);

        if ($method instanceof IsSignInMethod) {
            return $method;
        }

        return self::fromRoute(request()->route()?->getName());
    }
}

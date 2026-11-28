<?php

declare(strict_types=1);

namespace App\Domain\User\Casts;

use App\Domain\User\Contracts\Enums\IsSignInMethod;
use App\Domain\User\Support\SignInMethods;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @implements CastsAttributes<IsSignInMethod|null, IsSignInMethod|null>
 */
class AsSignInMethod implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?IsSignInMethod
    {
        if (! is_string($value)) {
            return null;
        }

        return SignInMethods::tryFind($value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        throw_unless(
            SignInMethods::all()->containsStrict($value),
            LogicException::class,
            "The {$key} of a sign-in entry must be a case of an enum in system.sign_in_log.methods.",
        );

        return (string) $value->value;
    }
}

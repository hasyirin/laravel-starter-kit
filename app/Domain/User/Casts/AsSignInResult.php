<?php

declare(strict_types=1);

namespace App\Domain\User\Casts;

use App\Domain\User\Contracts\Enums\IsSignInResult;
use App\Domain\User\Support\SignInResults;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @implements CastsAttributes<IsSignInResult|null, IsSignInResult|null>
 */
class AsSignInResult implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?IsSignInResult
    {
        if (! is_string($value)) {
            return null;
        }

        return SignInResults::tryFind($value);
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
            SignInResults::all()->containsStrict($value),
            LogicException::class,
            "The {$key} of a sign-in entry must be a case of an enum in system.sign_in_log.results.",
        );

        return (string) $value->value;
    }
}

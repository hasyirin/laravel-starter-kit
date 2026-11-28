<?php

declare(strict_types=1);

namespace App\Domain\User\Support;

use App\Domain\Shared\Common\Support\ConfigEnumCases;
use App\Domain\User\Contracts\Enums\IsSignInResult;
use Illuminate\Support\Collection;

final class SignInResults
{
    /**
     * @return Collection<string, IsSignInResult>
     */
    public static function all(): Collection
    {
        return ConfigEnumCases::registered('system.sign_in_log.results', IsSignInResult::class);
    }

    public static function tryFind(string $value): ?IsSignInResult
    {
        return self::all()->get($value);
    }
}

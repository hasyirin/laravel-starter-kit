<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Support;

use BackedEnum;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;

final class ConfigEnumCases
{
    /**
     * @template TCase of BackedEnum
     *
     * @param  class-string<TCase>  $contract
     * @return Collection<string, TCase>
     */
    public static function registered(string $configKey, string $contract): Collection
    {
        /** @var Collection<string, TCase> $registered */
        $registered = collect();

        collect(config()->array($configKey))
            ->flatMap(fn (mixed $class): array => self::casesOf($class, $configKey, $contract))
            ->each(function (BackedEnum $case) use ($registered, $configKey): void {
                throw_unless(is_string($case->value), InvalidArgumentException::class, "{$configKey} must list enums with string values.");

                $listed = $registered->get($case->value);

                if ($listed !== null) {
                    throw new LogicException(sprintf(
                        'The cases %s::%s and %s::%s in %s share the value [%s].',
                        $listed::class,
                        $listed->name,
                        $case::class,
                        $case->name,
                        $configKey,
                        $case->value,
                    ));
                }

                $registered->put($case->value, $case);
            });

        return $registered;
    }

    /**
     * @template TCase of BackedEnum
     *
     * @param  class-string<TCase>  $contract
     * @return array<int, TCase>
     */
    private static function casesOf(mixed $class, string $configKey, string $contract): array
    {
        throw_if(! is_string($class) || ! is_subclass_of($class, $contract), InvalidArgumentException::class, "{$configKey} must list {$contract} enums.");

        return $class::cases();
    }
}

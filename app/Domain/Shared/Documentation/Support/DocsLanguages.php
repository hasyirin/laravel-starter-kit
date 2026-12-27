<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Support;

use Illuminate\Support\Collection;
use InvalidArgumentException;

final class DocsLanguages
{
    public const string ATTRIBUTE = 'language';

    /**
     * @return Collection<int, string>
     */
    public static function all(): Collection
    {
        /** @var Collection<int, string> $languages */
        $languages = collect(config()->array('system.docs.languages', []))
            ->filter(fn (mixed $language): bool => is_string($language))
            ->values();

        throw_if($languages->isEmpty(), InvalidArgumentException::class, 'The docs need at least one language in system.docs.languages.');

        return $languages;
    }

    public static function main(): string
    {
        return self::all()->firstOrFail();
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Support;

use App\Domain\Shared\Letter\Enums\FieldType;
use App\Domain\Shared\Letter\Enums\SignerRequirement;
use Illuminate\Support\Collection;
use LogicException;

final class LetterPlaces
{
    private const string PLACE = 'place';

    private const string IMAGE = 'image';

    private const string NESTED_TABLE = 'nested table';

    private const array RESERVED_NAMES = ['referenceNumber', 'date', 'signerName', 'signerPosition', 'carbonCopies', 'carbonCopy', 'computerSigned', 'handSigned', 'extra'];

    /**
     * @return array<string, bool>
     */
    private static function reserved(WordLetterType $type): array
    {
        $signed = $type->offersComputerSigned();

        $carbonCopies = $type->offersCarbonCopies() ? [
            'carbonCopies' => false,
            '/carbonCopies' => false,
            'carbonCopy' => true,
            '/carbonCopy' => true,
            'carbonCopy.name' => true,
        ] : [];

        return [
            'referenceNumber' => true,
            'date' => true,
            'signerName' => $type->signer() !== SignerRequirement::Hidden,
            'signerPosition' => false,
            ...$carbonCopies,
            'computerSigned' => $signed,
            '/computerSigned' => $signed,
            'handSigned' => $signed,
            '/handSigned' => $signed,
        ];
    }

    /**
     * @param  list<string>  $places
     */
    public static function check(WordLetterType $type, array $places): void
    {
        $expected = self::places($type);
        $images = self::fieldPlaces($type)->filter(fn (string $kind): bool => $kind === self::IMAGE);
        $ordered = collect($places)
            ->map(function (string $place) use ($images): string {
                $name = str($place)->before(':')->value();

                return $images->has($name) ? $name : $place;
            })
            ->values();
        $present = $ordered->unique();

        $problems = collect()
            ->merge(self::clashes($type))
            ->merge(self::fieldPlaces($type)
                ->filter(fn (string $kind): bool => $kind === self::NESTED_TABLE)
                ->keys()
                ->map(fn (string $name): string => "the table column [{$name}] is a table, and a table in a table has no place"))
            ->merge($present
                ->reject(fn (string $place): bool => $expected->has($place))
                ->map(fn (string $place): string => "the place \${{$place}} is not a place of the letter type"))
            ->merge($expected
                ->filter()
                ->keys()
                ->diff($present)
                ->map(fn (string $place): string => "the place \${{$place}} is missing"))
            ->merge(self::unpairedBlocks($expected, $present))
            ->merge(self::misplacedBlocks($expected, $ordered));

        if ($problems->isEmpty()) {
            return;
        }

        $key = LetterTypes::keyOf($type);

        throw new LogicException("{$key}: the Word template does not fit the letter type: ".$problems->implode('; ').'.');
    }

    /**
     * @return Collection<string, bool>
     */
    private static function places(WordLetterType $type): Collection
    {
        $fields = self::fieldPlaces($type)
            ->reject(fn (string $kind): bool => $kind === self::NESTED_TABLE)
            ->map(fn (): bool => true);

        return collect(self::reserved($type))->merge($fields);
    }

    /**
     * @return Collection<string, string>
     */
    private static function fieldPlaces(WordLetterType $type): Collection
    {
        return self::placesOf($type->fields(), '', false)
            ->merge(self::placesOf($type->extraFields(), 'extra.', false));
    }

    /**
     * @param  list<Field>  $fields
     * @return Collection<string, string>
     */
    private static function placesOf(array $fields, string $prefix, bool $inTable): Collection
    {
        return collect($fields)->flatMap(function (Field $field) use ($prefix, $inTable): array {
            $key = $prefix.$field->name;

            return match ($field->type) {
                FieldType::Text, FieldType::Lines, FieldType::Date, FieldType::Number, FieldType::YesNo, FieldType::Choice => [$key => self::PLACE],
                FieldType::Image => [$key => self::IMAGE],
                FieldType::List => $inTable
                    ? [$key => self::PLACE]
                    : [$key => self::PLACE, '/'.$key => self::PLACE, $key.'.item' => self::PLACE],
                FieldType::Group => $inTable
                    ? self::placesOf($field->children, $key.'.', true)->all()
                    : self::placesOf($field->children, $key.'.', false)
                        ->prepend(self::PLACE, '/'.$key)
                        ->prepend(self::PLACE, $key)
                        ->all(),
                FieldType::Table => $inTable
                    ? [$key => self::NESTED_TABLE]
                    : self::placesOf($field->children, $key.'.', true)->all(),
            };
        });
    }

    /**
     * @return list<string>
     */
    private static function clashes(WordLetterType $type): array
    {
        return array_values(collect($type->fields())
            ->merge($type->extraFields())
            ->map(fn (Field $field): string => $field->name)
            ->intersect(self::RESERVED_NAMES)
            ->unique()
            ->map(fn (string $name): string => "the field name [{$name}] is reserved")
            ->all());
    }

    /**
     * @param  Collection<string, bool>  $expected
     * @param  Collection<int, string>  $present
     * @return list<string>
     */
    private static function unpairedBlocks(Collection $expected, Collection $present): array
    {
        return array_values(self::blocks($expected)
            ->flatMap(function (string $start) use ($expected, $present): array {
                $end = '/'.$start;

                return match (true) {
                    $present->contains($start) && $present->doesntContain($end) && ! $expected->get($end) => ["the block \${{$start}} has no end \${{$end}}"],
                    $present->contains($end) && $present->doesntContain($start) && ! $expected->get($start) => ["the block end \${{$end}} has no start \${{$start}}"],
                    default => [],
                };
            })
            ->all());
    }

    /**
     * @param  Collection<string, bool>  $expected
     * @return Collection<int, string>
     */
    private static function blocks(Collection $expected): Collection
    {
        return $expected
            ->keys()
            ->filter(fn (string $place): bool => str_starts_with($place, '/'))
            ->map(fn (string $end): string => substr($end, 1))
            ->values();
    }

    /**
     * @param  Collection<string, bool>  $expected
     * @param  Collection<int, string>  $ordered
     * @return list<string>
     */
    private static function misplacedBlocks(Collection $expected, Collection $ordered): array
    {
        return array_values(self::blocks($expected)
            ->flatMap(fn (string $block): array => self::misplaced($block, $ordered))
            ->all());
    }

    /**
     * @param  Collection<int, string>  $ordered
     * @return list<string>
     */
    private static function misplaced(string $block, Collection $ordered): array
    {
        $end = '/'.$block;
        $starts = $ordered->filter(fn (string $place): bool => $place === $block)->keys();
        $ends = $ordered->filter(fn (string $place): bool => $place === $end)->keys();

        $repeated = array_values(collect([$block => $starts->count(), $end => $ends->count()])
            ->filter(fn (int $count): bool => $count > 1)
            ->keys()
            ->map(fn (string $marker): string => "the block marker \${{$marker}} appears more than once")
            ->all());

        if ($repeated !== []) {
            return $repeated;
        }

        $startPosition = $starts->first();
        $endPosition = $ends->first();

        if ($startPosition === null || $endPosition === null) {
            return [];
        }

        if ($endPosition < $startPosition) {
            return ["the block end \${{$end}} comes before its start \${{$block}}"];
        }

        return array_values($ordered
            ->filter(fn (string $place, int $position): bool => str_starts_with(ltrim($place, '/'), $block.'.') && ($position < $startPosition || $position > $endPosition))
            ->unique()
            ->map(fn (string $place): string => "the place \${{$place}} is outside its block \${{$block}}")
            ->all());
    }
}

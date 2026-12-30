<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Actions\Rendering;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Letter\Enums\FieldType;
use App\Domain\Shared\Letter\Support\CarbonCopy;
use App\Domain\Shared\Letter\Support\Field;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterPlaces;
use App\Domain\Shared\Letter\Support\LetterTypes;
use App\Domain\Shared\Letter\Support\LetterView;
use App\Domain\Shared\Letter\Support\WordLetterType;
use App\Domain\Shared\Word\Support\WordTemplate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Locale;
use LogicException;
use RuntimeException;
use SensitiveParameter;

class FillLetterTemplate
{
    use Actionable;

    public function execute(WordLetterType $type, #[SensitiveParameter] LetterData $data, #[SensitiveParameter] LetterData $extra, LetterView $letter, ?Model $source = null): WordFile
    {
        $path = $type->templateFor($source);

        if (! in_array($path, $type->templates(), true)) {
            $key = LetterTypes::keyOf($type);

            throw new LogicException("{$key}: templateFor() gives the Word template [{$path}], but templates() does not list it, so the template check does not cover it.");
        }

        $template = WordTemplate::open($path);
        $places = $template->places();

        LetterPlaces::check($type, $places, $path);

        /** @var Collection<int, string> $imageFiles */
        $imageFiles = collect();

        try {
            $this->fillReserved($template, $type, $letter);
            $this->fillFields($template, $type, $type->fields(), $data, '', $places, $imageFiles);
            $this->fillFields($template, $type, $type->extraFields(), $extra, 'extra.', $places, $imageFiles);

            return $template->fill($letter->referenceNumber ?? LetterTypes::keyOf($type));
        } finally {
            File::delete($imageFiles->all());
        }
    }

    private function fillReserved(WordTemplate $template, WordLetterType $type, LetterView $letter): void
    {
        $template->values([
            'referenceNumber' => $letter->referenceNumber ?? '',
            'date' => $letter->formattedDate,
            'signerName' => $letter->signerName ?? '',
            'signerPosition' => $letter->signerPosition ?? '',
        ]);

        if ($type->offersCarbonCopies()) {
            $template->blocks('carbonCopies', $letter->carbonCopies === [] ? [] : [[]]);
            $template->blocks('carbonCopy', array_values(collect($letter->carbonCopies)
                ->map(fn (CarbonCopy $copy): array => ['carbonCopy.name' => $copy->name])
                ->all()));
        }

        $template->blocks('computerSigned', $letter->computerSigned ? [[]] : []);
        $template->blocks('handSigned', $letter->computerSigned ? [] : [[]]);
    }

    /**
     * @param  list<Field>  $fields
     * @param  list<string>  $places
     * @param  Collection<int, string>  $imageFiles
     */
    private function fillFields(WordTemplate $template, WordLetterType $type, array $fields, #[SensitiveParameter] LetterData $values, string $prefix, array $places, Collection $imageFiles): void
    {
        foreach ($fields as $field) {
            $key = $prefix.$field->name;
            $value = $values->{$field->name};

            match ($field->type) {
                FieldType::Group => $this->fillGroup($template, $type, $field, $key, $value, $places, $imageFiles),
                FieldType::List => $template->blocks($key, array_values(collect($this->items($value))
                    ->map(fn (#[SensitiveParameter] string $item): array => [$key.'.item' => $item])
                    ->all())),
                FieldType::Table => $this->fillTable($template, $type, $field, $key, $value, $places),
                FieldType::Image => $this->fillImage($template, $key, $value, $places, $imageFiles),
                FieldType::Text, FieldType::Lines, FieldType::Date, FieldType::Number, FieldType::YesNo, FieldType::Choice => $template->values([$key => $this->text($type, $field, $value)]),
            };
        }
    }

    /**
     * @param  list<string>  $places
     * @param  Collection<int, string>  $imageFiles
     */
    private function fillGroup(WordTemplate $template, WordLetterType $type, Field $group, string $key, #[SensitiveParameter] mixed $value, array $places, Collection $imageFiles): WordTemplate
    {
        if (! $value instanceof LetterData) {
            return $template->blocks($key, []);
        }

        $template->blocks($key, [[]]);
        $this->fillFields($template, $type, $group->children, $value, $key.'.', $places, $imageFiles);

        return $template;
    }

    /**
     * @param  list<string>  $places
     */
    private function fillTable(WordTemplate $template, WordLetterType $type, Field $table, string $key, #[SensitiveParameter] mixed $value, array $places): WordTemplate
    {
        $rowPlace = collect($this->cells($type, $table->children, null, $key.'.'))
            ->keys()
            ->first(fn (string $place): bool => in_array($place, $places, true));

        if ($rowPlace === null) {
            return $template;
        }

        $rows = array_values(collect(is_array($value) ? $value : [])
            ->map(fn (#[SensitiveParameter] mixed $row): array => $this->cells($type, $table->children, $row instanceof LetterData ? $row : null, $key.'.'))
            ->all());

        return $template->rows($rowPlace, $rows);
    }

    /**
     * @param  list<Field>  $columns
     * @return array<string, string>
     */
    private function cells(WordLetterType $type, array $columns, #[SensitiveParameter] ?LetterData $row, string $prefix): array
    {
        return collect($columns)
            ->flatMap(function (Field $column) use ($type, $row, $prefix): array {
                $key = $prefix.$column->name;
                $value = $row?->{$column->name};

                if ($column->type === FieldType::Group) {
                    return $this->cells($type, $column->children, $value instanceof LetterData ? $value : null, $key.'.');
                }

                return [$key => $this->text($type, $column, $value)];
            })
            ->all();
    }

    /**
     * @param  list<string>  $places
     * @param  Collection<int, string>  $imageFiles
     */
    private function fillImage(WordTemplate $template, string $key, #[SensitiveParameter] mixed $value, array $places, Collection $imageFiles): WordTemplate
    {
        if (! is_string($value)) {
            return $template->values(collect($places)
                ->filter(fn (string $place): bool => str($place)->before(':')->value() === $key)
                ->mapWithKeys(fn (string $place): array => [$place => ''])
                ->all());
        }

        $path = storage_path('framework/word/'.Str::uuid7());
        $imageFiles->push($path);

        $this->writeImage($value, $path);

        return $template->image($key, $path);
    }

    private function writeImage(#[SensitiveParameter] string $dataUri, string $path): void
    {
        $mimeType = str($dataUri)->between('data:', ';base64,')->value();
        $contents = base64_decode(str($dataUri)->after(';base64,')->value(), true);

        throw_if($contents === false, InvalidArgumentException::class, 'The image is not a base64 data URI.');

        File::ensureDirectoryExists(dirname($path));

        if ($mimeType !== 'image/webp') {
            File::put($path, $contents);

            return;
        }

        $image = imagecreatefromstring($contents);

        throw_if($image === false, RuntimeException::class, 'The WebP image cannot be read.');

        imagesavealpha($image, true);

        throw_unless(imagepng($image, $path), RuntimeException::class, 'The WebP image cannot be converted to PNG.');
    }

    private function text(WordLetterType $type, Field $field, #[SensitiveParameter] mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return match ($field->type) {
            FieldType::Text, FieldType::Lines, FieldType::Number => is_string($value) || is_int($value) || is_float($value) ? (string) $value : throw new LogicException("The field [{$field->name}] has no text value."),
            FieldType::Date => $value instanceof CarbonImmutable ? $type->letterDate($value) : throw new LogicException("The field [{$field->name}] has no date value."),
            FieldType::Choice => $this->choiceLabel($field, $value),
            FieldType::YesNo => $this->yesNo($type, $value === true),
            FieldType::List => implode("\n", $this->items($value)),
            FieldType::Group, FieldType::Table, FieldType::Image => throw new LogicException("The field [{$field->name}] has no text value."),
        };
    }

    private function choiceLabel(Field $field, #[SensitiveParameter] mixed $value): string
    {
        throw_unless(is_string($value), LogicException::class, "The field [{$field->name}] has no choice value.");

        return $field->options[$value] ?? $value;
    }

    private function yesNo(WordLetterType $type, bool $value): string
    {
        $key = $value ? 'letters/letters.yes' : 'letters/letters.no';

        return (string) __($key, locale: (string) Locale::getPrimaryLanguage($type->locale()));
    }

    /**
     * @return list<string>
     */
    private function items(#[SensitiveParameter] mixed $value): array
    {
        return array_values(collect(is_array($value) ? $value : [])
            ->map(fn (#[SensitiveParameter] mixed $item): string => is_string($item) ? $item : '')
            ->all());
    }
}

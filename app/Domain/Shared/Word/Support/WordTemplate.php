<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Support;

use App\Domain\Shared\Common\Support\WordFile;
use DateTimeInterface;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use LogicException;
use PhpOffice\PhpWord\Settings;
use Stringable;
use Throwable;
use ZipArchive;

/**
 * @phpstan-type Value string|int|float|Stringable|RawXml|null
 */
final class WordTemplate
{
    private bool $filled = false;

    private function __construct(private readonly WordTemplateProcessor $processor) {}

    public static function open(string $path): self
    {
        throw_if(Settings::isOutputEscapingEnabled(), LogicException::class, 'The PhpWord output escaping setting is on. The kit escapes Word template values itself, so the setting would escape them twice.');

        throw_unless(is_file($path), InvalidArgumentException::class, "The Word template [{$path}] is not a file.");

        $zip = new ZipArchive;

        throw_unless($zip->open($path, ZipArchive::RDONLY) === true, InvalidArgumentException::class, "The Word template [{$path}] is not a Word file.");

        $zip->close();

        $template = new self(new WordTemplateProcessor($path));

        throw_unless($template->processor->hasMainPart(), InvalidArgumentException::class, "The Word template [{$path}] is not a Word file.");

        return $template;
    }

    public function __destruct()
    {
        try {
            $this->processor->zip()->close();
        } catch (Throwable) {
            // A fill already closes the zip, and a second close throws.
        }

        File::delete($this->processor->getTempDocumentFilename());
    }

    /**
     * @param  array<string, Value>  $values
     */
    public function values(array $values): static
    {
        $this->processor->setValues(collect($values)->map($this->escape(...))->all());

        return $this;
    }

    /**
     * @param  list<array<string, Value>>  $rows
     */
    public function rows(string $place, array $rows): static
    {
        $this->processor->cloneRowAndSetValues($place, collect($rows)
            ->values()
            ->map(fn (array $row): array => collect($row)->map($this->escape(...))->all())
            ->all());

        return $this;
    }

    /**
     * @param  list<array<string, Value>>  $copies
     */
    public function blocks(string $name, array $copies): static
    {
        $this->processor->cloneBlock($name, 0, true, false, collect($copies)
            ->values()
            ->map(fn (array $copy): array => collect($copy)
                ->map(fn (mixed $value): string => $this->processor->replaceCarriageReturns($this->escape($value)))
                ->all())
            ->all());

        return $this;
    }

    public function image(string $place, string $path, ?int $width = null, ?int $height = null): static
    {
        $realPath = realpath($path);

        throw_if($realPath === false || ! is_file($realPath), InvalidArgumentException::class, "The image [{$path}] is not a local file.");

        throw_if($width !== null && $width <= 0, InvalidArgumentException::class, 'An image width must be above zero.');

        throw_if($height !== null && $height <= 0, InvalidArgumentException::class, 'An image height must be above zero.');

        $this->processor->setImageValue($place, collect(['path' => $realPath, 'width' => $width, 'height' => $height])
            ->whereNotNull()
            ->all());

        return $this;
    }

    /**
     * @return list<string>
     */
    public function places(): array
    {
        return $this->processor->places();
    }

    public function fill(string $name): WordFile
    {
        throw_if($this->filled, LogicException::class, 'The Word template is already filled. Open it again to fill another Word document.');

        $this->filled = true;
        $unfilled = $this->processor->getVariables();
        $path = $this->processor->save();

        try {
            if ($unfilled !== []) {
                throw new LogicException('The Word template has unfilled places: '.implode(', ', $unfilled).'.');
            }

            return WordFile::named($name, 'document', File::get($path));
        } finally {
            File::delete($path);
        }
    }

    private function escape(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof RawXml) {
            throw_if(str($value->xml)->contains(["\r", "\n"]), InvalidArgumentException::class, 'A raw value cannot contain a line break. Write the Word XML for the break.');

            return $value->xml;
        }

        throw_if($value instanceof DateTimeInterface, InvalidArgumentException::class, 'A Word template cannot take a date. The caller must format the date as text.');

        throw_if(! is_string($value) && ! is_int($value) && ! is_float($value) && ! $value instanceof Stringable, InvalidArgumentException::class, 'A Word template takes only text, numbers, raw values, and null. The caller must format the value as text.');

        throw_if(is_float($value) && ! is_finite($value), InvalidArgumentException::class, 'A Word template takes only finite numbers.');

        return str(htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
            ->replaceMatches('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '')
            ->replace(['$', '{'], ['&#36;', '&#123;'])
            ->value();
    }
}

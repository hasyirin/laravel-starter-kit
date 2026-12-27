<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Support;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;

class Document
{
    private const string CODE_BLOCK = '/^ *```.*?^ *```$/ms';

    private const string CODE_BLOCK_OR_SECTION = '/(^ *```.*?^ *```$)|<!-- generated:([a-z0-9-]+)((?: [a-z0-9-]+="[^"]*")*) -->\n.*?<!-- \/generated:\2 -->/ms';

    private const string MARKER = '/^<!-- generated:([a-z0-9-]+)((?: [a-z0-9-]+="[^"]*")*) -->$/';

    private const string HEADING = '/^ {0,3}#{1,6}(?:[ \t]|$)/';

    private const string LINK = '/!?\[[^\]]*\]\(([^)\s]+)\)/';

    public function __construct(private readonly string $contents) {}

    /**
     * @param  callable(string, array<string, string>): string  $render
     */
    public function render(callable $render): string
    {
        preg_match_all(self::CODE_BLOCK_OR_SECTION, $this->contents, $matches);
        $sections = collect($matches[1])
            ->filter(fn (string $codeBlock): bool => $codeBlock === '')
            ->count();
        $markers = preg_match_all('/^<!-- generated:/m', preg_replace(self::CODE_BLOCK, '', $this->contents) ?? '');

        throw_if($markers !== $sections, InvalidArgumentException::class, 'A generated section has no matching closing marker.');

        return preg_replace_callback(self::CODE_BLOCK_OR_SECTION, function (array $match) use ($render): string {
            if ($match[1] !== '') {
                return $match[0];
            }

            $content = trim($render($match[2], $this->options($match[3])));

            return "<!-- generated:{$match[2]}{$match[3]} -->\n\n{$content}\n\n<!-- /generated:{$match[2]} -->";
        }, $this->contents) ?? throw new RuntimeException(preg_last_error_msg());
    }

    /**
     * @return list<array{line: int, reference: string}>
     */
    public function references(): array
    {
        return array_values($this->written()
            ->flatMap(fn (array $line): array => collect($this->matches('/`([^`]+)`/', $line['text']))
                ->map(fn (string $reference): array => ['line' => $line['line'], 'reference' => $reference])
                ->all())
            ->all());
    }

    /**
     * @return list<array{line: int, name: string, options: array<string, string>}>
     */
    public function markers(): array
    {
        return array_values(collect($this->lines())
            ->flatMap(function (array $line): array {
                if (preg_match(self::MARKER, $line['text'], $marker) !== 1) {
                    return [];
                }

                return [['line' => $line['line'], 'name' => $marker[1], 'options' => $this->options($marker[2])]];
            })
            ->all());
    }

    /**
     * @return list<array{line: int, level: int}>
     */
    public function headings(): array
    {
        return array_values($this->written()
            ->filter(fn (array $line): bool => preg_match(self::HEADING, $line['text']) === 1)
            ->map(fn (array $line): array => ['line' => $line['line'], 'level' => strspn(ltrim($line['text']), '#')])
            ->all());
    }

    /**
     * @return list<array{line: int, target: string}>
     */
    public function links(): array
    {
        return array_values($this->written()
            ->flatMap(fn (array $line): array => collect($this->matches(self::LINK, (string) preg_replace('/`[^`]+`/', '', $line['text'])))
                ->map(fn (string $target): array => ['line' => $line['line'], 'target' => $target])
                ->all())
            ->all());
    }

    /**
     * @return Collection<int, array{line: int, text: string, generated: false}>
     */
    private function written(): Collection
    {
        return collect($this->lines())->reject(fn (array $line): bool => $line['generated']);
    }

    /**
     * @return list<array{line: int, text: string, generated: bool}>
     */
    private function lines(): array
    {
        $lines = [];
        $generated = false;
        $fenced = false;

        foreach (explode("\n", $this->contents) as $index => $text) {
            if (str_starts_with(ltrim($text), '```')) {
                $fenced = ! $fenced;

                continue;
            }

            if ($fenced) {
                continue;
            }

            $closing = str_starts_with($text, '<!-- /generated:');

            if (str_starts_with($text, '<!-- generated:')) {
                $generated = true;
            }

            $lines[] = ['line' => $index + 1, 'text' => $text, 'generated' => $generated || $closing];

            if ($closing) {
                $generated = false;
            }
        }

        return $lines;
    }

    /**
     * @return array<string, string>
     */
    private function options(string $attributes): array
    {
        preg_match_all('/([a-z0-9-]+)="([^"]*)"/', $attributes, $options);

        return collect($options[1])
            ->mapWithKeys(fn (string $name, int $index): array => [$name => $options[2][$index]])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function matches(string $pattern, string $subject): array
    {
        preg_match_all($pattern, $subject, $matches);

        return $matches[1];
    }
}

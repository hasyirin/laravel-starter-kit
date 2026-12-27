<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Support;

class MarkdownTable
{
    /**
     * @param  list<string>  $headers
     * @param  array<int, list<string>>  $rows
     */
    public static function render(array $headers, array $rows): string
    {
        $headers = self::escape($headers);
        $rows = collect($rows)->map(self::escape(...))->all();

        $widths = array_values(collect($headers)
            ->map(fn (string $header, int $column): int => max([
                mb_strwidth($header),
                ...collect($rows)->map(fn (array $row): int => mb_strwidth($row[$column]))->values()->all(),
            ]))
            ->all());

        $separator = collect($widths)
            ->map(fn (int $width): string => str_repeat('-', $width + 2))
            ->implode('|');

        $body = collect($rows)
            ->map(fn (array $row): string => self::row($row, $widths))
            ->values()
            ->all();

        return implode("\n", [
            self::row($headers, $widths),
            "|{$separator}|",
            ...$body,
        ]);
    }

    /**
     * @param  list<string>  $cells
     * @return list<string>
     */
    private static function escape(array $cells): array
    {
        return array_values(collect($cells)->map(fn (string $cell): string => str_replace('|', '\\|', $cell))->all());
    }

    /**
     * @param  list<string>  $cells
     * @param  list<int>  $widths
     */
    private static function row(array $cells, array $widths): string
    {
        $padded = collect($cells)
            ->map(fn (string $cell, int $column): string => $cell.str_repeat(' ', $widths[$column] - mb_strwidth($cell)))
            ->implode(' | ');

        return "| {$padded} |";
    }
}

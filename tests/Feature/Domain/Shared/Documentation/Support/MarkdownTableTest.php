<?php

declare(strict_types=1);

use App\Domain\Shared\Documentation\Support\MarkdownTable;

test('a pipe in a header or a cell is escaped, and the columns stay aligned', function (): void {
    expect(MarkdownTable::render(['A|B', 'C'], [['x', 'y|z'], ['long text', '']]))->toBe(<<<'MD'
        | A\|B      | C    |
        |-----------|------|
        | x         | y\|z |
        | long text |      |
        MD);
});

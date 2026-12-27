<?php

declare(strict_types=1);

use App\Domain\Shared\Documentation\Support\Translations;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config([
        'system.docs.languages' => ['en', 'ms'],
        'system.languages' => ['en' => 'English', 'ms' => 'Bahasa Melayu'],
    ]);
    $this->docs = sys_get_temp_dir().'/docs-'.Str::random(8);
    File::ensureDirectoryExists("{$this->docs}/modules/ms");
    $this->translations = new Translations($this->docs, 'docs');
});

afterEach(function (): void {
    File::deleteDirectory($this->docs);
});

/**
 * @return list<string>
 */
function translationProblems(Translations $translations): array
{
    return $translations->findings()->pluck('problem')->all();
}

function moduleDoc(string $title, string $language = '', string $body = ''): string
{
    $attribute = $language === '' ? '' : " language=\"{$language}\"";

    return implode("\n", [
        "# {$title}",
        '',
        "<!-- generated:languages{$attribute} -->",
        '<!-- /generated:languages -->',
        '',
        '## Rules',
        '',
        "<!-- generated:test-rules{$attribute} path=\"tests/Feature\" -->",
        '<!-- /generated:test-rules -->',
        $body,
    ]);
}

test('the languages line of a main file shows its own language in bold and links each translation', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms'));

    expect($this->translations->links('modules/permission.md'))->toBe('**English** | [Bahasa Melayu](ms/permission.md)');
});

test('the languages line of a translation links the main file and shows its own language in bold', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms'));

    expect($this->translations->links('modules/ms/permission.md'))->toBe('[English](../permission.md) | **Bahasa Melayu**');
});

test('the languages line follows the order of the docs languages, and a language without a name shows its code in capitals', function (): void {
    config(['system.docs.languages' => ['en', 'ms', 'zh']]);
    File::ensureDirectoryExists("{$this->docs}/modules/zh");
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms'));
    File::put("{$this->docs}/modules/zh/permission.md", moduleDoc('Permissions', 'zh'));

    expect($this->translations->links('modules/zh/permission.md'))->toBe('[English](../permission.md) | [Bahasa Melayu](../ms/permission.md) | **ZH**')
        ->and($this->translations->links('modules/permission.md'))->toBe('**English** | [Bahasa Melayu](ms/permission.md) | [ZH](zh/permission.md)');
});

test('the languages line is empty without another version of the file, and outside the module docs', function (string $path): void {
    File::ensureDirectoryExists("{$this->docs}/modules/drafts");
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms'));
    File::put("{$this->docs}/modules/letters.md", moduleDoc('Letters'));
    File::put("{$this->docs}/modules/drafts/permission.md", moduleDoc('Draft'));
    File::put("{$this->docs}/permission.md", moduleDoc('Guide'));

    expect($this->translations->links($path))->toBe('');
})->with([
    'a main file without a translation' => ['modules/letters.md'],
    'a folder that is not a docs language' => ['modules/drafts/permission.md'],
    'a file outside the module docs' => ['permission.md'],
]);

test('a correct translation has no problem', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions', body: "\nSee [Letters](letters.md) and [ADRs](../adr/kit).\n"));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms', "\nLihat [Surat](../letters.md#top) dan [ADR](../../adr/kit).\n"));
    File::put("{$this->docs}/modules/letters.md", "# Letters\n");
    File::ensureDirectoryExists("{$this->docs}/adr/kit");

    expect(translationProblems($this->translations))->toBeEmpty();
});

test('a main file without a translation is not a problem', function (): void {
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n");

    expect(translationProblems($this->translations))->toBeEmpty();
});

test('with one docs language a file in a language folder is not a translation', function (): void {
    config(['system.docs.languages' => ['en']]);
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n### Peraturan\n\nLihat [Surat](missing.md).\n");
    File::put("{$this->docs}/modules/ms/orphan.md", "# Yatim\n");

    expect(translationProblems($this->translations))->toBeEmpty()
        ->and($this->translations->links('modules/permission.md'))->toBe('');
});

test('a folder with the code of the main docs language does not hold translations', function (): void {
    File::ensureDirectoryExists("{$this->docs}/modules/en");
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/en/permission.md", "# Permissions\n");

    expect(translationProblems($this->translations))->toBeEmpty()
        ->and($this->translations->links('modules/en/permission.md'))->toBe('');
});

test('a translation needs its main file', function (): void {
    File::put("{$this->docs}/modules/ms/orphan.md", moduleDoc('Yatim', 'ms'));

    expect(translationProblems($this->translations))->toBe(['docs/modules/ms/orphan.md is a translation of docs/modules/orphan.md, which does not exist']);
});

test('each marker in a translation names the language of its folder', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", str_replace('languages language="ms"', 'languages', moduleDoc('Kebenaran', 'ms')));
    File::put("{$this->docs}/modules/letters.md", moduleDoc('Letters'));
    File::put("{$this->docs}/modules/ms/letters.md", str_replace('test-rules language="ms"', 'test-rules language="en"', moduleDoc('Surat', 'ms')));

    expect(translationProblems($this->translations))->toBe([
        'docs/modules/ms/letters.md:8 has a generated:test-rules marker without language="ms"',
        'docs/modules/ms/permission.md:3 has a generated:languages marker without language="ms"',
    ]);
});

test('a translation has the generated sections of its main file, in the same order', function (string $translation, string $problem): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", $translation);

    expect(translationProblems($this->translations))->toBe([$problem]);
})->with([
    'another option' => [
        str_replace('path="tests/Feature"', 'path="tests/Unit"', moduleDoc('Kebenaran', 'ms')),
        'docs/modules/ms/permission.md:8 has generated:test-rules path="tests/Unit" where docs/modules/permission.md:8 has generated:test-rules path="tests/Feature"',
    ],
    'a missing section' => [
        "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n<!-- /generated:languages -->\n\n## Peraturan\n",
        'docs/modules/ms/permission.md has no more headings or generated sections where docs/modules/permission.md:8 has generated:test-rules path="tests/Feature"',
    ],
    'an extra section' => [
        moduleDoc('Kebenaran', 'ms', "<!-- generated:erd language=\"ms\" -->\n<!-- /generated:erd -->\n"),
        'docs/modules/ms/permission.md:10 has generated:erd where docs/modules/permission.md has no more headings or generated sections',
    ],
]);

test('a generated section stays below the same heading as in the main file', function (): void {
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n\n<!-- generated:languages -->\n<!-- /generated:languages -->\n\n## One\n\n## Two\n\n<!-- generated:test-rules path=\"tests/Feature\" -->\n<!-- /generated:test-rules -->\n");
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n<!-- /generated:languages -->\n\n## Satu\n\n<!-- generated:test-rules language=\"ms\" path=\"tests/Feature\" -->\n<!-- /generated:test-rules -->\n\n## Dua\n");

    expect(translationProblems($this->translations))->toBe([
        'docs/modules/ms/permission.md:8 has generated:test-rules path="tests/Feature" where docs/modules/permission.md:8 has a level 2 heading',
    ]);
});

test('the order of the options in a marker and the language attribute make no difference', function (): void {
    File::put("{$this->docs}/modules/permission.md", "# Permissions\n\n<!-- generated:languages -->\n<!-- /generated:languages -->\n\n<!-- generated:transitions model=\"App\\Letter\" language=\"en\" heading=\"3\" -->\n<!-- /generated:transitions -->\n");
    File::put("{$this->docs}/modules/ms/permission.md", "# Kebenaran\n\n<!-- generated:languages language=\"ms\" -->\n<!-- /generated:languages -->\n\n<!-- generated:transitions heading=\"3\" language=\"ms\" model=\"App\\Letter\" -->\n<!-- /generated:transitions -->\n");

    expect(translationProblems($this->translations))->toBeEmpty();
});

test('a translation has the headings of its main file, at the same levels', function (string $translation, string $problem): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions', body: "\n### Notes\n"));
    File::put("{$this->docs}/modules/ms/permission.md", $translation);

    expect(translationProblems($this->translations))->toBe([$problem]);
})->with([
    'another level' => [
        moduleDoc('Kebenaran', 'ms', "\n## Nota\n"),
        'docs/modules/ms/permission.md:11 has a level 2 heading where docs/modules/permission.md:11 has a level 3 heading',
    ],
    'a missing heading' => [
        moduleDoc('Kebenaran', 'ms'),
        'docs/modules/ms/permission.md has no more headings or generated sections where docs/modules/permission.md:11 has a level 3 heading',
    ],
    'an extra heading' => [
        moduleDoc('Kebenaran', 'ms', "\n### Nota\n\n#### Lagi\n"),
        'docs/modules/ms/permission.md:13 has a level 4 heading where docs/modules/permission.md has no more headings or generated sections',
    ],
]);

test('a heading in a code block or in a generated section does not count', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", str_replace(
        "<!-- /generated:languages -->\n",
        "## Generated\n<!-- /generated:languages -->\n\n```markdown\n## Example\n```\n",
        moduleDoc('Kebenaran', 'ms'),
    ));

    expect(translationProblems($this->translations))->toBeEmpty();
});

test('a translation and its main file each need a languages section, and each missing one shows once', function (): void {
    $withoutLanguages = fn (string $contents): string => str_replace(["<!-- generated:languages -->\n<!-- /generated:languages -->\n", "<!-- generated:languages language=\"ms\" -->\n<!-- /generated:languages -->\n"], '', $contents);
    config(['system.docs.languages' => ['en', 'ms', 'zh']]);
    File::ensureDirectoryExists("{$this->docs}/modules/zh");
    File::put("{$this->docs}/modules/permission.md", $withoutLanguages(moduleDoc('Permissions')));
    File::put("{$this->docs}/modules/ms/permission.md", $withoutLanguages(moduleDoc('Kebenaran', 'ms')));
    File::put("{$this->docs}/modules/zh/permission.md", "# Permissions\n\n## Rules\n\n<!-- generated:test-rules language=\"zh\" path=\"tests/Feature\" -->\n<!-- /generated:test-rules -->\n\n<!-- generated:languages language=\"zh\" -->\n<!-- /generated:languages -->\n");

    expect(translationProblems($this->translations))->toBe([
        'docs/modules/ms/permission.md has no generated:languages section',
        'docs/modules/permission.md has no generated:languages section',
    ]);
});

test('each relative link in a translation leads to a file or a folder', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms', implode("\n", [
        '',
        'See [Missing](missing.md#part), ![Chart](chart.png), [Main](../permission.md), and [Top](#rules).',
        'See [Site](https://example.com/missing.md), [Mail](mailto:a@example.com), and [Root](/missing.md).',
        'See `[Code](missing-code.md)`.',
        '```markdown',
        '[Fenced](missing-fence.md)',
        '```',
    ])));
    File::put("{$this->docs}/modules/ms/permission.md", str_replace(
        "<!-- /generated:languages -->\n",
        "[Generated](missing-generated.md)\n<!-- /generated:languages -->\n",
        File::get("{$this->docs}/modules/ms/permission.md"),
    ));

    expect(translationProblems($this->translations))->toBe([
        'docs/modules/ms/permission.md:12 links to [missing.md#part], which is not a file',
        'docs/modules/ms/permission.md:12 links to [chart.png], which is not a file',
    ]);
});

test('the problems follow the sorted order of the translations', function (): void {
    config(['system.docs.languages' => ['en', 'zh', 'ms']]);
    File::ensureDirectoryExists("{$this->docs}/modules/zh");
    File::put("{$this->docs}/modules/zh/b.md", '# B');
    File::put("{$this->docs}/modules/ms/b.md", '# B');
    File::put("{$this->docs}/modules/ms/a.md", '# A');

    expect(translationProblems($this->translations))->toBe([
        'docs/modules/ms/a.md is a translation of docs/modules/a.md, which does not exist',
        'docs/modules/ms/b.md is a translation of docs/modules/b.md, which does not exist',
        'docs/modules/zh/b.md is a translation of docs/modules/b.md, which does not exist',
    ]);
});

test('only a difference from the main file is a drift', function (): void {
    File::put("{$this->docs}/modules/permission.md", moduleDoc('Permissions'));
    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms', "\n[Missing](missing.md)\n"));

    expect($this->translations->findings()->pluck('drift')->all())->toBe([false]);

    File::put("{$this->docs}/modules/ms/permission.md", moduleDoc('Kebenaran', 'ms', "\n## Nota\n"));

    expect($this->translations->findings()->pluck('drift')->all())->toBe([true]);
});

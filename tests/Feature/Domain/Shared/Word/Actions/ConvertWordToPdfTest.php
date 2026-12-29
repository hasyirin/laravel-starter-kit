<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\PdfFile;
use App\Domain\Shared\Common\Support\WordFile;
use App\Domain\Shared\Word\Actions\ConvertWordToPdf;
use App\Domain\Shared\Word\Contracts\WordEngine;
use App\Domain\Shared\Word\Engines\GotenbergEngine;
use App\Domain\Shared\Word\Engines\SofficeEngine;
use App\Domain\Shared\Word\Support\WordTemplate;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Settings;

function fakeWordEngine(): WordEngine
{
    $engine = new class implements WordEngine
    {
        /** @var list<list<string>> */
        public array $calls = [];

        public function pdf(#[SensitiveParameter] array $documents): string
        {
            $this->calls[] = $documents;

            return '%PDF '.implode('|', $documents);
        }
    };

    app()->instance(WordEngine::class, $engine);

    return $engine;
}

/**
 * @param  array{title: string, body: string, rows: list<array{item: string, amount: string}>, note: string}  $values
 */
function exampleWordDocument(string $name, array $values): WordFile
{
    return WordTemplate::open(base_path('tests/Fixtures/Word/example.docx'))
        ->values(['title' => $values['title'], 'body' => $values['body']])
        ->rows('item', $values['rows'])
        ->blocks('note', [['text' => $values['note']]])
        ->image('crest', base_path('tests/Fixtures/Files/pixel.png'))
        ->fill($name);
}

test('one Word document gives one PDF file', function (): void {
    $engine = fakeWordEngine();

    $file = ConvertWordToPdf::make()->execute('Permit 1', new WordFile('a.docx', 'first'));

    expect($file)->toBeInstanceOf(PdfFile::class)
        ->and($file->content)->toBe('%PDF first')
        ->and($engine->calls)->toBe([['first']]);
});

test('several Word documents go to the engine in order', function (): void {
    $engine = fakeWordEngine();

    $file = ConvertWordToPdf::make()->execute('permits', new WordFile('a.docx', 'first'), new WordFile('b.docx', 'second'), new WordFile('c.docx', 'third'));

    expect($engine->calls)->toBe([['first', 'second', 'third']])
        ->and($file->content)->toBe('%PDF first|second|third');
});

test('the PDF file takes its name from the given name, with a fallback', function (string $name, string $expected): void {
    fakeWordEngine();

    expect(ConvertWordToPdf::make()->execute($name, new WordFile('a.docx', 'first'))->name)->toBe($expected);
})->with([
    'name' => ['Permit 1/2026', 'permit-1-2026.pdf'],
    'empty name' => ['', 'document.pdf'],
]);

test('a conversion with no Word document is refused', function (): void {
    $engine = fakeWordEngine();

    expect(fn (): PdfFile => ConvertWordToPdf::make()->execute('permits'))->toThrow(InvalidArgumentException::class)
        ->and($engine->calls)->toBe([]);
});

test('the Word engine is soffice by default', function (): void {
    expect(config('word.driver'))->toBe('soffice')
        ->and(resolve(WordEngine::class))->toBeInstanceOf(SofficeEngine::class);
});

test('the Word engine is Gotenberg for the gotenberg driver', function (): void {
    config(['word.driver' => 'gotenberg']);

    expect(resolve(WordEngine::class))->toBeInstanceOf(GotenbergEngine::class);
});

test('an unknown Word driver is refused', function (): void {
    config(['word.driver' => 'pandoc']);

    resolve(WordEngine::class);
})->throws(LogicException::class, 'The Word driver [pandoc] is not soffice or gotenberg.');

test('a real conversion joins filled Word documents into one PDF with the embedded font', function (): void {
    $binary = config()->string('word.soffice.binary');

    if (trim((string) shell_exec('command -v '.escapeshellarg($binary))) === '') {
        if (env('CI')) {
            $this->fail("{$binary} (LibreOffice) is required for this test in CI.");
        }

        $this->markTestSkipped("{$binary} (LibreOffice) is not installed.");
    }

    collect(['pdftotext' => 'poppler-utils', 'pdfinfo' => 'poppler-utils', 'pdffonts' => 'poppler-utils', 'pdfimages' => 'poppler-utils', 'fc-list' => 'fontconfig'])->each(
        fn (string $package, string $tool) => expect(shell_exec("command -v {$tool}"))->not->toBeEmpty("{$tool} ({$package}) is required for this test."),
    );

    $interFamilies = collect(explode("\n", (string) shell_exec('fc-list : family')))
        ->flatMap(fn (string $line): array => explode(',', $line))
        ->map(fn (string $family): string => trim($family))
        ->filter(fn (string $family): bool => in_array(strtolower($family), ['inter', 'inter variable'], true));

    if ($interFamilies->isNotEmpty()) {
        $reason = 'Inter is installed on this machine, so the PDF can use it without the embedded font, and the font proof is void: '.$interFamilies->implode(', ');

        if (env('CI')) {
            $this->fail($reason);
        }

        $this->markTestSkipped($reason);
    }

    $temporary = storage_path('framework/testing/'.str()->uuid7());
    File::ensureDirectoryExists($temporary);
    Settings::setTempDir($temporary);
    $path = storage_path('framework/testing/'.str()->uuid7().'.pdf');
    $wordDirectory = storage_path('framework/word/'.Str::freezeUuids());

    try {
        $file = ConvertWordToPdf::make()->execute(
            'Permits 2026',
            exampleWordDocument('first', [
                'title' => 'Alpha Permit',
                'body' => "Alpha body line one\nAlpha body line two",
                'rows' => [['item' => 'Alpha lamp', 'amount' => '10.00'], ['item' => 'Alpha desk', 'amount' => '20.00']],
                'note' => 'Alpha note',
            ]),
            exampleWordDocument('second', [
                'title' => 'Bravo Permit',
                'body' => "Bravo body line one\nBravo body line two",
                'rows' => [['item' => 'Bravo chair', 'amount' => '30.00'], ['item' => 'Bravo shelf', 'amount' => '40.00']],
                'note' => 'Bravo note',
            ]),
        );

        File::put($path, $file->content);

        $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($path).' -');
        $info = (string) shell_exec('pdfinfo '.escapeshellarg($path));
        $fonts = collect(explode("\n", (string) shell_exec('pdffonts '.escapeshellarg($path))))->skip(2);
        $images = collect(explode("\n", trim((string) shell_exec('pdfimages -list '.escapeshellarg($path)))))
            ->skip(2)
            ->map(fn (string $line): array => preg_split('/\s+/', trim($line)) ?: [])
            ->filter(fn (array $columns): bool => ($columns[2] ?? null) === 'image');

        expect($file->name)->toBe('permits-2026.pdf')
            ->and($text)->toMatch('/Alpha Permit.*Alpha body line one.*Alpha body line two.*Alpha lamp.*10\.00.*Alpha desk.*20\.00.*Alpha note.*Bravo Permit.*Bravo body line one.*Bravo body line two.*Bravo chair.*30\.00.*Bravo shelf.*40\.00.*Bravo note/s')
            ->and($text)->toMatch('/Alpha body line one[^\S\n]*\n\s*Alpha body line two/')
            ->and($text)->toMatch('/Bravo body line one[^\S\n]*\n\s*Bravo body line two/')
            ->and($info)->toMatch('/^Pages:\s+2$/m')
            ->and($images->map(fn (array $columns): string => $columns[0])->values()->all())->toBe(['1', '2'])
            ->and($fonts->contains(fn (string $line): bool => preg_match('/^[A-Z]{6}\+Inter-\S+\s.*\syes\s+(yes|no)\s+(yes|no)\s+\d+\s+\d+\s*$/', $line) === 1))
            ->toBeTrue("No embedded Inter font in the PDF:\n".$fonts->implode("\n"))
            ->and(File::glob($temporary.'/PhpWord*'))->toBeEmpty()
            ->and(File::exists($wordDirectory))->toBeFalse();
    } finally {
        Str::createUuidsNormally();
        Settings::setTempDir('');
        File::deleteDirectory($temporary);
        File::delete($path);
    }
})->group('soffice');

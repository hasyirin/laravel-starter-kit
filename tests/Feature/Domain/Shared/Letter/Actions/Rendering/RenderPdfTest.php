<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Actions\Rendering\RenderPdf;
use App\Domain\User\Support\Preferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Spatie\Browsershot\Browsershot;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;

it('renders a view to a pdf', function (): void {
    Pdf::fake();

    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello'], Preferences::current())->save('hello.pdf');

    Pdf::assertSaved(fn (PdfBuilder $pdf): bool => str_contains($pdf->html, 'Hello'));
});

it('marks a draft', function (): void {
    config(['system.locale' => 'en-MY']);
    Pdf::fake();

    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello'], Preferences::current(), draft: true)->save('draft.pdf');
    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello'], Preferences::current())->save('final.pdf');

    Pdf::assertSaved(fn (PdfBuilder $pdf, string $path): bool => $path === 'draft.pdf' && str_contains($pdf->html, __('letters/letters.draft')));
    Pdf::assertSaved(fn (PdfBuilder $pdf, string $path): bool => $path === 'final.pdf' && ! str_contains($pdf->html, __('letters/letters.draft')));
});

it('formats dates in the letter locale and time zone', function (): void {
    Pdf::fake();
    $date = CarbonImmutable::parse('2026-03-10');

    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello', 'date' => $date], new Preferences('Asia/Kuala_Lumpur', 'ms-MY'))->save('ms.pdf');
    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello', 'date' => $date], new Preferences('Asia/Kuala_Lumpur', 'en-MY'))->save('en.pdf');

    Pdf::assertSaved(fn (PdfBuilder $pdf, string $path): bool => $path === 'ms.pdf' && str_contains($pdf->html, 'Mac'));
    Pdf::assertSaved(fn (PdfBuilder $pdf, string $path): bool => $path === 'en.pdf' && str_contains($pdf->html, 'Mar'));
});

it('takes the text language from the letter locale without a language', function (): void {
    app()->setLocale('en');
    Pdf::fake();

    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello'], new Preferences('Asia/Kuala_Lumpur', 'ms-MY'), draft: true)->save('default.pdf');

    Pdf::assertSaved(fn (PdfBuilder $pdf): bool => str_contains($pdf->html, '<html lang="ms">') && str_contains($pdf->html, '>Draf</span>'));
    expect(app()->getLocale())->toBe('en');
});

it('renders the text in the given language and the date in the letter locale', function (string $requestLanguage, string $language, string $locale, string $draft, string $date): void {
    app()->setLocale($requestLanguage);
    Pdf::fake();

    RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello', 'date' => CarbonImmutable::parse('2026-03-10')], new Preferences('Asia/Kuala_Lumpur', $locale), draft: true, language: $language)->save('language.pdf');

    Pdf::assertSaved(fn (PdfBuilder $pdf): bool => str_contains($pdf->html, "<html lang=\"{$language}\">")
        && str_contains($pdf->html, ">{$draft}</span>")
        && str_contains($pdf->html, $date));
    expect(app()->getLocale())->toBe($requestLanguage);
})->with([
    'English text with a Malay date' => ['ms', 'en', 'ms-MY', 'Draft', '10 Mac 2026'],
    'Malay text with an English date' => ['en', 'ms', 'en-MY', 'Draf', '10 Mar 2026'],
]);

it('restores the request language after a failed render in another language', function (): void {
    app()->setLocale('en');

    expect(fn (): PdfBuilder => RenderPdf::make()->execute('tests::letters.missing', [], Preferences::current(), language: 'ms'))
        ->toThrow(InvalidArgumentException::class)
        ->and(app()->getLocale())->toBe('en');
});

it('prints html in letter data as text', function (): void {
    Pdf::fake();

    RenderPdf::make()->execute('tests::letters.plain', ['title' => '<b>bold</b>'], Preferences::current())->save('escaped.pdf');

    Pdf::assertSaved(fn (PdfBuilder $pdf): bool => str_contains($pdf->html, '&lt;b&gt;') && ! str_contains($pdf->html, '<b>bold</b>'));
});

/**
 * @return array<string, string>
 */
function renderPdfNodeEnv(string $basePath): array
{
    $callback = RenderPdf::make()->execute('tests::letters.plain', ['title' => 'Hello'], Preferences::current())->getCustomizeBrowsershotCallback();
    app()->setBasePath($basePath);

    $browsershot = new class extends Browsershot
    {
        /**
         * @return array<string, string>
         */
        public function nodeEnv(): array
        {
            return $this->nodeEnvVars;
        }
    };

    expect($callback)->not->toBeNull();
    $callback($browsershot);

    return $browsershot->nodeEnv();
}

it('uses the Chrome in the app folder when the folder exists', function (): void {
    $root = storage_path('framework/testing/'.str()->uuid7());
    File::ensureDirectoryExists("{$root}/.cache/puppeteer");

    try {
        expect(renderPdfNodeEnv($root))->toBe(['PUPPETEER_CACHE_DIR' => "{$root}/.cache/puppeteer"]);
    } finally {
        File::deleteDirectory($root);
    }
});

it('uses the default Chrome folder when the app folder has none', function (): void {
    expect(renderPdfNodeEnv(storage_path('framework/testing/'.str()->uuid7())))->toBeEmpty();
});

it('loads no local file', function (): void {
    $path = storage_path('framework/testing/'.str()->uuid7().'.pdf');

    RenderPdf::make()->execute('tests::letters.file-image', ['imagePath' => base_path('tests/Fixtures/Files/pixel.png')], Preferences::current())->save($path);

    expect(shell_exec('pdftotext '.escapeshellarg($path).' -'))->toContain('No local image')
        ->and(shell_exec('pdfimages -list '.escapeshellarg($path)))->not->toMatch('/^\s*1\s/m');

    File::delete($path);
})->group('chrome');

it('hides the view data in its own frame of the trace of a failed render', function (): void {
    $frame = null;
    $ignoreArgs = ini_get('zend.exception_ignore_args');
    ini_set('zend.exception_ignore_args', '0');

    try {
        RenderPdf::make()->execute('tests::letters.missing', ['identityNumber' => '900101-14-5555'], Preferences::current());
    } catch (InvalidArgumentException $invalidArgumentException) {
        $frame = collect($invalidArgumentException->getTrace())->first(fn (array $frame): bool => ($frame['class'] ?? null) === RenderPdf::class && $frame['function'] === 'execute');
    } finally {
        ini_set('zend.exception_ignore_args', (string) $ignoreArgs);
    }

    expect($frame['args'][1] ?? null)->toBeInstanceOf(SensitiveParameterValue::class);
});

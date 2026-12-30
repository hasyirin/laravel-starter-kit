<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Actions\Rendering\RenderLetter;
use App\Domain\Shared\Letter\Support\LetterData;
use App\Domain\Shared\Letter\Support\LetterType;
use App\Domain\Shared\Letter\Support\LetterView;
use App\Domain\Shared\Organization\Models\Organization;
use App\Domain\Shared\Word\Contracts\WordEngine;
use App\Domain\Shared\Word\Exceptions\WordConversionFailed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\Settings;
use PHPUnit\Framework\ExpectationFailedException;
use Spatie\LaravelPdf\Facades\Pdf;
use Tests\Fixtures\Support\PrintedNoticeLetter;
use Tests\Fixtures\Support\WordNoticeLetter;
use Tests\Fixtures\Word\FakeWordEngine;

beforeEach(function (): void {
    config(['system.locale' => 'en-MY']);
    config(['system.letters.types' => ['printed' => PrintedNoticeLetter::class, 'word' => WordNoticeLetter::class]]);
    $this->organization = Organization::factory()->create(['name' => 'Acme Sdn Bhd']);
});

function renderLetter(LetterType $type, bool $draft, ?string $referenceNumber = 'W/7'): string
{
    $date = CarbonImmutable::parse('2026-03-01');

    return RenderLetter::make()->execute(
        $type,
        $type->letterData(test()->organization, $date),
        LetterData::from($type->extraFields(), ['remark' => 'Reminder']),
        new LetterView($referenceNumber, $date, $type->letterDate($date), null, null, [], null, false),
        $draft,
    );
}

test('a Blade letter renders through Chrome with the draft mark of a preview', function (bool $draft): void {
    Pdf::fake();
    $engine = FakeWordEngine::bind();

    renderLetter(new PrintedNoticeLetter, $draft);

    $draft ? Pdf::assertSee('Draft') : Pdf::assertDontSee('Draft');
    expect($engine->documents)->toBeEmpty();
})->with(['preview' => true, 'print' => false]);

test('a Word letter fills its template and converts it without Chrome', function (): void {
    Pdf::fake();
    $engine = FakeWordEngine::bind();

    $pdf = renderLetter(new WordNoticeLetter, draft: false);

    expect($pdf)->toStartWith('%PDF')
        ->and($engine->documents)->toHaveCount(1)
        ->and($engine->lastText())->toContain('Our reference: W/7', 'Acme Sdn Bhd', 'Remark: Reminder')
        ->and(fn () => Pdf::assertSee('Acme'))->toThrow(ExpectationFailedException::class, 'No PDF was generated and saved');
});

test('a Word preview has the draft mark in the language of the type', function (string $locale, string $mark): void {
    config(['system.locale' => $locale]);
    FakeWordEngine::bind();

    $pdf = renderLetter(new WordNoticeLetter, draft: true, referenceNumber: null);

    expect($pdf)->toStartWith('%PDF')->toContain("({$mark}) Tj");
})->with([
    'en-MY' => ['en-MY', 'DRAFT'],
    'ms-MY' => ['ms-MY', 'DRAF'],
]);

test('a Word print has no draft mark', function (): void {
    $engine = FakeWordEngine::bind();

    expect(renderLetter(new WordNoticeLetter, draft: false))->toBe($engine->output);
});

test('a failed Word conversion throws', function (): void {
    $engine = Mockery::mock(WordEngine::class);
    $engine->shouldReceive('pdf')->andThrow(WordConversionFailed::make('fake', 'it failed.'));
    app()->instance(WordEngine::class, $engine);

    renderLetter(new WordNoticeLetter, draft: true);
})->throws(WordConversionFailed::class);

test('a Word render leaves no temporary Word file, also when the conversion fails', function (bool $fails): void {
    $temporary = storage_path('framework/testing/'.str()->uuid7());
    File::ensureDirectoryExists($temporary);
    Settings::setTempDir($temporary);
    FakeWordEngine::bind();

    if ($fails) {
        $engine = Mockery::mock(WordEngine::class);
        $engine->shouldReceive('pdf')->andThrow(WordConversionFailed::make('fake', 'it failed.'));
        app()->instance(WordEngine::class, $engine);
    }

    try {
        $render = fn (): string => renderLetter(new WordNoticeLetter, draft: true);

        if ($fails) {
            expect($render)->toThrow(WordConversionFailed::class);
        } else {
            expect($render())->toStartWith('%PDF');
        }

        expect(File::files($temporary))->toBeEmpty();
    } finally {
        Settings::setTempDir('');
        File::deleteDirectory($temporary);
    }
})->with(['converted' => false, 'failed' => true]);

test('a real Word preview is a PDF with the letter text and the draft mark', function (): void {
    $binary = config()->string('word.soffice.binary');

    if (trim((string) shell_exec('command -v '.escapeshellarg($binary))) === '') {
        if (env('CI')) {
            $this->fail("{$binary} (LibreOffice) is required for this test in CI.");
        }

        $this->markTestSkipped("{$binary} (LibreOffice) is not installed.");
    }

    expect(shell_exec('command -v pdftotext'))->not->toBeEmpty('pdftotext (poppler-utils) is required for this test.');

    $path = storage_path('framework/testing/'.str()->uuid7().'.pdf');

    try {
        $pdf = renderLetter(new WordNoticeLetter, draft: true, referenceNumber: 'W/7');
        File::put($path, $pdf);
        $text = (string) shell_exec('pdftotext '.escapeshellarg($path).' -');

        expect($pdf)->toStartWith('%PDF')->toContain('(DRAFT) Tj')
            ->and($text)->toContain('Our reference: W/7', 'Acme Sdn Bhd', 'Remark: Reminder');
    } finally {
        File::delete($path);
    }
})->group('soffice');

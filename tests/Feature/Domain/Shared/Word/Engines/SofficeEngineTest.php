<?php

declare(strict_types=1);

use App\Domain\Shared\Word\Engines\SofficeEngine;
use App\Domain\Shared\Word\Exceptions\WordConversionFailed;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * @param  list<array{0: float, 1: float}>  $sizes
 */
function sofficePdf(array $sizes): string
{
    $pdf = new FPDF;
    collect($sizes)->each(fn (array $size) => $pdf->AddPage($size[0] > $size[1] ? 'L' : 'P', $size));

    return $pdf->Output('S');
}

/**
 * @return list<array{0: float, 1: float}>
 */
function sofficePageSizes(string $content): array
{
    $pdf = new Fpdi;
    $pages = $pdf->setSourceFile(StreamReader::createByString($content));

    return collect(range(1, $pages))
        ->map(function (int $page) use ($pdf): array {
            $size = $pdf->getTemplateSize($pdf->importPage($page));

            return [round($size['width'], 1), round($size['height'], 1)];
        })
        ->all();
}

/**
 * @param  Closure(string): ?string  $pdfFor
 * @return Collection<int, PendingProcess>
 */
function fakeSoffice(Closure $pdfFor): Collection
{
    $runs = collect();

    Process::fake(function (PendingProcess $process) use ($pdfFor, $runs) {
        $runs->push($process);
        $command = collect($process->command);
        $outdir = $command->get($command->search('--outdir') + 1);

        $command
            ->filter(fn (string $argument): bool => str($argument)->endsWith('.docx'))
            ->each(function (string $file) use ($outdir, $pdfFor): void {
                $pdf = $pdfFor((string) file_get_contents($file));

                if ($pdf !== null) {
                    file_put_contents($outdir.'/'.basename($file, '.docx').'.pdf', $pdf);
                }
            });

        return Process::result();
    });

    return $runs;
}

function sofficeOutdir(PendingProcess $process): string
{
    $command = collect($process->command);

    return $command->get($command->search('--outdir') + 1);
}

test('soffice runs once for all documents', function (): void {
    $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));

    resolve(SofficeEngine::class)->pdf(['first', 'second', 'third']);

    expect($runs)->toHaveCount(1);

    $command = collect($runs->first()->command);
    $outdir = sofficeOutdir($runs->first());
    $profile = str("{$outdir}/profile")
        ->explode('/')
        ->map(fn (string $segment): string => rawurlencode($segment))
        ->implode('/');
    expect($command->slice(0, 7)->values()->all())->toBe([
        'soffice',
        '--headless',
        "-env:UserInstallation=file://{$profile}",
        '--convert-to',
        'pdf',
        '--outdir',
        $outdir,
    ])
        ->and($command->slice(7)->values()->all())->toBe([$outdir.'/0000.docx', $outdir.'/0001.docx', $outdir.'/0002.docx'])
        ->and($outdir)->toStartWith(storage_path('framework/word/'))
        ->and($runs->first()->environment)->toBe(['HOME' => $outdir]);
});

test('each soffice run has its own profile folder', function (): void {
    $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));

    resolve(SofficeEngine::class)->pdf(['first']);
    resolve(SofficeEngine::class)->pdf(['first']);

    expect($runs)->toHaveCount(2)
        ->and(collect($runs[0]->command)->get(2))->not->toBe(collect($runs[1]->command)->get(2));
});

test('soffice uses the configured binary and timeout', function (): void {
    config(['word.soffice.binary' => '/opt/libreoffice/program/soffice', 'word.timeout' => 45]);
    $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));

    resolve(SofficeEngine::class)->pdf(['first']);

    expect(collect($runs->first()->command)->first())->toBe('/opt/libreoffice/program/soffice')
        ->and($runs->first()->timeout)->toBe(45);
});

test('soffice returns the PDF of one document unchanged', function (): void {
    $pdf = sofficePdf([[210, 297], [210, 297]]);
    fakeSoffice(fn (string $document): string => $pdf);

    expect(resolve(SofficeEngine::class)->pdf(['first']))->toBe($pdf);
});

test('soffice joins several documents in order and keeps each page size', function (): void {
    $pdfs = [
        'first' => sofficePdf([[210, 297]]),
        'second' => sofficePdf([[297, 210], [148, 210]]),
        'third' => sofficePdf([[100, 150]]),
    ];
    fakeSoffice(fn (string $document): string => $pdfs[$document]);

    $joined = resolve(SofficeEngine::class)->pdf(['first', 'second', 'third']);

    expect($joined)->toStartWith('%PDF')
        ->and(sofficePageSizes($joined))->toBe([[210.0, 297.0], [297.0, 210.0], [148.0, 210.0], [100.0, 150.0]]);
});

test('soffice refuses an empty list of documents', function (): void {
    $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf([]))->toThrow(InvalidArgumentException::class)
        ->and($runs)->toBeEmpty();
});

test('soffice fails on a non-zero exit', function (): void {
    Process::fake(fn (): mixed => Process::result(errorOutput: 'boom', exitCode: 1));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['secret document']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getMessage())->toContain('soffice')
                ->not->toContain('secret document');
        });
});

test('the soffice exit message names the exit code and the error output', function (): void {
    Process::fake(fn (): mixed => Process::result(errorOutput: "  Error: source file could not be loaded\n", exitCode: 81));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getMessage())->toContain('code 81')
                ->toContain('Error: source file could not be loaded');
        });
});

test('the soffice exit message keeps only the first 500 characters of the error output', function (): void {
    Process::fake(fn (): mixed => Process::result(errorOutput: str_repeat('a', 500).'z'.str_repeat('q', 99), exitCode: 1));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getMessage())->toContain(str_repeat('a', 500))
                ->not->toContain('z')
                ->not->toContain('q');
        });
});

test('soffice fails when it times out', function (): void {
    Process::fake(fn (PendingProcess $process): never => throw new ProcessTimedOutException(
        new SymfonyProcessTimedOutException(new SymfonyProcess(['soffice']), SymfonyProcessTimedOutException::TYPE_GENERAL),
        Process::result()->withCommand('soffice'),
    ));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getPrevious())->toBeInstanceOf(ProcessTimedOutException::class);
        });
});

test('soffice fails when an output file is missing', function (): void {
    fakeSoffice(fn (string $document): ?string => $document === 'second' ? null : sofficePdf([[210, 297]]));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first', 'second']))->toThrow(WordConversionFailed::class);
});

test('soffice fails when the output is not a PDF', function (): void {
    fakeSoffice(fn (string $document): string => 'not a pdf');

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))->toThrow(WordConversionFailed::class);
});

test('soffice fails when a PDF to join cannot be read', function (): void {
    fakeSoffice(fn (string $document): string => $document === 'second' ? '%PDF-1.4 broken' : sofficePdf([[210, 297]]));

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first', 'second']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getPrevious())->not->toBeNull();
        });
});

test('soffice fails when the binary does not exist', function (): void {
    config(['word.soffice.binary' => 'soffice-missing-'.str()->uuid7()]);

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))->toThrow(WordConversionFailed::class);
});

test('soffice removes its folder after success and failure', function (): void {
    $runs = fakeSoffice(fn (string $document): ?string => $document === 'first' ? sofficePdf([[210, 297]]) : null);

    resolve(SofficeEngine::class)->pdf(['first']);

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['second']))->toThrow(WordConversionFailed::class)
        ->and($runs)->toHaveCount(2)
        ->and(sofficeOutdir($runs[0]))->not->toBeDirectory()
        ->and(sofficeOutdir($runs[1]))->not->toBeDirectory();
});

test('soffice converts documents in order when the list has other keys', function (array $documents): void {
    $pdfs = [
        'first' => sofficePdf([[210, 297]]),
        'second' => sofficePdf([[100, 150]]),
    ];
    $runs = fakeSoffice(fn (string $document): string => $pdfs[$document]);

    $joined = resolve(SofficeEngine::class)->pdf($documents);

    $outdir = sofficeOutdir($runs->first());
    expect(collect($runs->first()->command)->slice(7)->values()->all())->toBe([$outdir.'/0000.docx', $outdir.'/0001.docx'])
        ->and(sofficePageSizes($joined))->toBe([[210.0, 297.0], [100.0, 150.0]]);
})->with([
    'integer keys' => [[5 => 'first', 9 => 'second']],
    'string keys' => [['b' => 'first', 'a' => 'second']],
]);

test('soffice encodes the profile folder as a file URL', function (): void {
    $uuid = Str::uuid7()->toString();
    $storage = storage_path("framework/testing/word engine #1 %{$uuid}");
    $original = app()->storagePath();
    app()->useStoragePath($storage);

    try {
        $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));

        resolve(SofficeEngine::class)->pdf(['first']);

        $outdir = sofficeOutdir($runs->first());
        $tail = "/word%20engine%20%231%20%25{$uuid}/framework/word/".basename($outdir).'/profile';

        expect($outdir)->toContain('word engine #1 %')
            ->and(collect($runs->first()->command)->get(2))
            ->toStartWith('-env:UserInstallation=file:///')
            ->toEndWith($tail);
    } finally {
        app()->useStoragePath($original);
        File::deleteDirectory($storage);
    }
});

test('soffice fails when it cannot make its work folder', function (): void {
    $storage = storage_path('framework/testing/word-read-only-'.Str::uuid7());
    File::ensureDirectoryExists($storage);
    chmod($storage, 0555);
    $original = app()->storagePath();
    app()->useStoragePath($storage);

    try {
        if (is_writable($storage)) {
            $this->markTestSkipped('The user can write to a read-only folder, for example root.');
        }

        $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));

        expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))
            ->toThrow(function (WordConversionFailed $exception): void {
                expect($exception->getPrevious())->toBeInstanceOf(ErrorException::class);
            })
            ->and($runs)->toBeEmpty();
    } finally {
        app()->useStoragePath($original);
        chmod($storage, 0755);
        File::deleteDirectory($storage);
    }
});

test('soffice fails and removes its work folder when it cannot write a document', function (): void {
    $runs = fakeSoffice(fn (string $document): string => sofficePdf([[210, 297]]));
    $folders = collect();
    File::partialMock()
        ->shouldReceive('put')
        ->andReturnUsing(function (string $path) use ($folders): never {
            $folders->push(dirname($path));

            throw new ErrorException('file_put_contents(): Write of 5 bytes failed with errno=28 No space left on device');
        });

    expect(fn (): string => resolve(SofficeEngine::class)->pdf(['first']))
        ->toThrow(function (WordConversionFailed $exception): void {
            expect($exception->getPrevious())->toBeInstanceOf(ErrorException::class);
        })
        ->and($runs)->toBeEmpty()
        ->and($folders)->toHaveCount(1)
        ->and($folders->first())->toStartWith(storage_path('framework/word/'))
        ->and($folders->first())->not->toBeDirectory();
});

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Engines;

use App\Domain\Shared\Word\Contracts\WordEngine;
use App\Domain\Shared\Word\Exceptions\WordConversionFailed;
use ErrorException;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use InvalidArgumentException;
use SensitiveParameter;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
use UnexpectedValueException;

final class SofficeEngine implements WordEngine
{
    public function pdf(#[SensitiveParameter] array $documents): string
    {
        throw_if($documents === [], InvalidArgumentException::class, 'Give at least one Word document to convert.');

        $directory = storage_path('framework/word/'.Str::uuid7());

        try {
            return $this->join($this->convert($directory, $this->write($directory, $documents)));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * @param  list<string>  $documents
     * @return Collection<int, string>
     */
    private function write(string $directory, #[SensitiveParameter] array $documents): Collection
    {
        try {
            File::ensureDirectoryExists($directory);

            return collect($documents)
                ->values()
                ->map(function (#[SensitiveParameter] string $document, int $index) use ($directory): string {
                    $name = str((string) $index)->padLeft(4, '0')->value();
                    File::put("{$directory}/{$name}.docx", $document);

                    return $name;
                });
        } catch (ErrorException $errorException) {
            throw WordConversionFailed::make('soffice', "it could not write the documents to {$directory}. {$errorException->getMessage()}", $errorException);
        }
    }

    /**
     * @param  Collection<int, string>  $names
     * @return Collection<int, string>
     */
    private function convert(string $directory, Collection $names): Collection
    {
        $profile = str("{$directory}/profile")
            ->explode('/')
            ->map(fn (string $segment): string => rawurlencode($segment))
            ->implode('/');

        try {
            $result = Process::timeout(config()->integer('word.timeout'))
                ->env(['HOME' => $directory])
                ->run([
                    config()->string('word.soffice.binary'),
                    '--headless',
                    "-env:UserInstallation=file://{$profile}",
                    '--convert-to',
                    'pdf',
                    '--outdir',
                    $directory,
                    ...$names->map(fn (string $name): string => "{$directory}/{$name}.docx")->all(),
                ]);
        } catch (ProcessException $processException) {
            throw WordConversionFailed::make('soffice', $processException->getMessage(), $processException);
        }

        if ($result->failed()) {
            $output = str($result->errorOutput())->trim()->limit(500)->value();

            throw WordConversionFailed::make('soffice', "it exited with code {$result->exitCode()}. {$output}");
        }

        return $names->map(function (string $name) use ($directory): string {
            $path = "{$directory}/{$name}.pdf";

            if (! is_file($path)) {
                throw WordConversionFailed::make('soffice', "it wrote no PDF for {$name}.docx.");
            }

            $pdf = File::get($path);

            if (! str($pdf)->startsWith('%PDF')) {
                throw WordConversionFailed::make('soffice', "the output for {$name}.docx is not a PDF.");
            }

            return $pdf;
        });
    }

    /**
     * @param  Collection<int, string>  $pdfs
     */
    private function join(#[SensitiveParameter] Collection $pdfs): string
    {
        if ($pdfs->count() === 1) {
            return $pdfs->sole();
        }

        try {
            $joined = new Fpdi;

            $pdfs->each(function (#[SensitiveParameter] string $pdf) use ($joined): void {
                $pages = $joined->setSourceFile(StreamReader::createByString($pdf));

                collect(range(1, $pages))->each(function (int $page) use ($joined): void {
                    $template = $joined->importPage($page);
                    $size = $joined->getTemplateSize($template);

                    throw_unless(is_array($size), UnexpectedValueException::class, "FPDI gave no size for page {$page}.");

                    $joined->AddPage($size['orientation'], [$size['width'], $size['height']]);
                    $joined->useTemplate($template);
                });
            });

            $joinedPdf = $joined->Output('S');
        } catch (Exception $exception) {
            throw WordConversionFailed::make('soffice', "FPDI could not join the PDFs. {$exception->getMessage()}", $exception);
        }

        if (! is_string($joinedPdf)) {
            throw WordConversionFailed::make('soffice', 'FPDI returned no PDF.');
        }

        return $joinedPdf;
    }
}

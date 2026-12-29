<?php

declare(strict_types=1);

namespace Tests\Fixtures\Word;

use App\Domain\Shared\Word\Contracts\WordEngine;
use DOMDocument;
use FPDF;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;
use ZipArchive;

final class FakeWordEngine implements WordEngine
{
    /** @var list<string> */
    public array $documents = [];

    public ?string $output = null;

    public static function bind(): self
    {
        $engine = new self;
        app()->instance(WordEngine::class, $engine);

        return $engine;
    }

    public function pdf(#[SensitiveParameter] array $documents): string
    {
        $this->documents = [...$this->documents, ...$documents];

        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->AddPage();
        $pdf->Text(20, 20, 'Word letter');

        $output = $pdf->Output('S');

        throw_unless(is_string($output), LogicException::class, 'FPDF returned no PDF.');

        return $this->output = $output;
    }

    public function lastText(): string
    {
        $document = array_last($this->documents) ?? throw new LogicException('The fake Word engine got no document.');
        $path = storage_path('framework/testing/'.Str::uuid7().'.docx');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $document);

        try {
            $zip = new ZipArchive;
            $zip->open($path);
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
        } finally {
            File::delete($path);
        }

        $dom = new DOMDocument;
        $dom->loadXML($xml);

        return (string) $dom->documentElement?->textContent;
    }
}

<?php

declare(strict_types=1);

use App\Domain\Shared\Letter\Actions\Rendering\StampDraftMark;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

function draftMarkInput(): string
{
    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetFont('Helvetica', '', 12);
    $pdf->AddPage('P');
    $pdf->Text(20, 20, 'Portrait page');
    $pdf->AddPage('L');
    $pdf->Text(20, 20, 'Landscape page');

    return $pdf->Output('S');
}

/**
 * @return list<array{0: float, 1: float, 2: string}>
 */
function draftMarkPageSizes(string $content): array
{
    $pdf = new Fpdi;
    $pages = $pdf->setSourceFile(StreamReader::createByString($content));

    return collect(range(1, $pages))
        ->map(function (int $page) use ($pdf): array {
            $size = $pdf->getTemplateSize($pdf->importPage($page));

            return [round($size['width'], 1), round($size['height'], 1), $size['orientation']];
        })
        ->all();
}

/**
 * @return list<string>
 */
function draftMarkPageStreams(string $content): array
{
    preg_match_all('/stream\n(.*?)\nendstream/s', $content, $matches);

    return collect($matches[1])
        ->filter(fn (string $stream): bool => str($stream)->contains('/TPL'))
        ->values()
        ->all();
}

/**
 * @return list<array{length: float, fontSize: float}>
 */
function draftMarkTexts(string $content, string $mark, float $pageWidth): array
{
    return collect(draftMarkPageStreams($content))
        ->map(function (string $stream) use ($mark, $pageWidth): array {
            preg_match('/BT ([\d.-]+) [\d.-]+ Td \('.$mark.'\) Tj/', $stream, $text);
            preg_match_all('/\/F\d+ ([\d.]+) Tf/', $stream, $fonts);

            return ['length' => $pageWidth - 2 * (float) $text[1], 'fontSize' => (float) collect($fonts[1])->last()];
        })
        ->all();
}

test('the stamped PDF keeps the page count and the size and orientation of each page', function (): void {
    $stamped = StampDraftMark::make()->execute(draftMarkInput(), 'Draft');

    expect(draftMarkPageSizes($stamped))->toBe([
        [210.0, 297.0, 'P'],
        [297.0, 210.0, 'L'],
    ]);
});

test('the draft mark is drawn in upper case, rotated, on top of every page', function (): void {
    $streams = draftMarkPageStreams(StampDraftMark::make()->execute(draftMarkInput(), 'Draft'));

    expect($streams)->toHaveCount(2);

    collect($streams)->each(function (string $stream): void {
        $templatePosition = strpos($stream, ' Do Q');
        $markPosition = strpos($stream, '(DRAFT) Tj');

        expect($templatePosition)->toBeInt()
            ->and($markPosition)->toBeInt()
            ->and($markPosition)->toBeGreaterThan($templatePosition)
            ->and($stream)->toContain('0.70711 0.70711 -0.70711 0.70711')
            ->and($stream)->toContain('/GS1 gs');
    });
});

test('the draft mark is half transparent through an ExtGState, which raises the PDF version to 1.4', function (): void {
    $stamped = StampDraftMark::make()->execute(draftMarkInput(), 'Draft');

    expect($stamped)->toStartWith('%PDF-1.4')
        ->and($stamped)->toContain('/Type /ExtGState')
        ->and($stamped)->toContain('/ca 0.500')
        ->and($stamped)->toContain('/ExtGState <<');
});

test('on an A4 page the draft mark spans 60 percent of the page diagonal', function (string $text, string $mark): void {
    $texts = draftMarkTexts(StampDraftMark::make()->execute(draftMarkInput(), $text), $mark, 595.28);

    expect($texts[0]['length'])->toEqualWithDelta(0.6 * hypot(595.28, 841.89), 0.05);
})->with(['English' => ['Draft', 'DRAFT'], 'Malay' => ['Draf', 'DRAF']]);

test('on a long page the rotated draft mark shrinks to stay inside the page', function (string $text, string $mark): void {
    $input = new FPDF('P', 'mm', [50, 400]);
    $input->AddPage();

    $shortSide = 50 / 25.4 * 72;

    $texts = draftMarkTexts(StampDraftMark::make()->execute($input->Output('S'), $text), $mark, $shortSide);
    $halfBox = ($texts[0]['length'] + 0.718 * $texts[0]['fontSize']) / (2 * M_SQRT2);

    expect($texts)->toHaveCount(1)
        ->and($halfBox)->toBeLessThanOrEqual($shortSide / 2 + 0.01)
        ->and($halfBox)->toBeGreaterThan($shortSide / 2 - 0.5);
})->with(['English' => ['Draft', 'DRAFT'], 'Malay' => ['Draf', 'DRAF']]);

test('a Malay draft mark is stamped on every page', function (): void {
    $stamped = StampDraftMark::make()->execute(draftMarkInput(), 'Draf');

    expect(substr_count($stamped, '(DRAF) Tj'))->toBe(2);
});

test('bytes that are not a PDF throw a runtime exception that wraps the FPDI error', function (): void {
    try {
        StampDraftMark::make()->execute('not a pdf', 'Draft');
    } catch (RuntimeException $runtimeException) {
        expect($runtimeException::class)->toBe(RuntimeException::class)
            ->and($runtimeException->getMessage())->toStartWith('FPDI could not stamp the draft mark.')
            ->and($runtimeException->getPrevious())->toBeInstanceOf(Exception::class);

        return;
    }

    $this->fail('No exception was thrown.');
});

test('a draft mark without text throws', function (): void {
    StampDraftMark::make()->execute(draftMarkInput(), '  ');
})->throws(InvalidArgumentException::class, 'The draft mark text is empty.');

test('a draft mark with no Windows-1252 form throws', function (): void {
    StampDraftMark::make()->execute(draftMarkInput(), '草稿');
})->throws(InvalidArgumentException::class, 'The draft mark text cannot be converted to Windows-1252.');

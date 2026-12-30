<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Actions\Rendering;

use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use App\Domain\Shared\Letter\Support\DraftMarkPdf;
use ErrorException;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use setasign\Fpdi\PdfParser\StreamReader;
use UnexpectedValueException;

final class StampDraftMark
{
    use Actionable;

    private const float ANGLE = 45;

    private const float ALPHA = 0.5;

    private const int GRAY = 192;

    private const float DIAGONAL_SHARE = 0.6;

    private const float CAP_HEIGHT = 0.718;

    public function execute(#[SensitiveParameter] string $pdf, string $text): string
    {
        $mark = $this->encode($text);

        try {
            $stamped = new DraftMarkPdf('P', 'pt');
            $stamped->SetCompression(false);
            $pages = $stamped->setSourceFile(StreamReader::createByString($pdf));

            throw_if($pages < 1, UnexpectedValueException::class, 'The PDF has no pages.');

            collect(range(1, $pages))->each(function (int $page) use ($stamped, $mark): void {
                $template = $stamped->importPage($page);
                $size = $stamped->getTemplateSize($template);

                throw_unless(is_array($size), UnexpectedValueException::class, "FPDI gave no size for page {$page}.");

                $stamped->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $stamped->useTemplate($template);
                $this->stamp($stamped, $mark, $stamped->number($size['width']), $stamped->number($size['height']));
            });

            $output = $stamped->Output('S');
        } catch (Exception $exception) {
            throw new RuntimeException("FPDI could not stamp the draft mark. {$exception->getMessage()}", 0, previous: $exception);
        }

        throw_unless(is_string($output), RuntimeException::class, 'FPDI returned no PDF.');

        return $output;
    }

    private function encode(string $text): string
    {
        $upper = str($text)->trim()->upper()->value();

        try {
            $encoded = iconv('UTF-8', 'Windows-1252', $upper);
        } catch (ErrorException $errorException) {
            throw new InvalidArgumentException('The draft mark text cannot be converted to Windows-1252.', $errorException->getCode(), previous: $errorException);
        }

        throw_if($encoded === false, InvalidArgumentException::class, 'The draft mark text cannot be converted to Windows-1252.');
        throw_if($encoded === '', InvalidArgumentException::class, 'The draft mark text is empty.');

        return $encoded;
    }

    private function stamp(DraftMarkPdf $pdf, string $mark, float $width, float $height): void
    {
        $pdf->SetFont('Helvetica', 'B', 100);
        $widthAt100 = $pdf->number($pdf->GetStringWidth($mark));
        $diagonalLength = self::DIAGONAL_SHARE * hypot($width, $height);
        $fittingLength = M_SQRT2 * min($width, $height) / (1 + 100 * self::CAP_HEIGHT / $widthAt100);
        $length = min($diagonalLength, $fittingLength);
        $fontSize = 100 * $length / $widthAt100;
        $pdf->SetFont('Helvetica', 'B', $fontSize);
        $pdf->SetTextColor(self::GRAY);

        $centerX = $width / 2;
        $centerY = $height / 2;
        $left = $centerX - $pdf->number($pdf->GetStringWidth($mark)) / 2;
        $baseline = $centerY + $fontSize * self::CAP_HEIGHT / 2;

        $pdf->drawRotated(self::ANGLE, $centerX, $centerY, self::ALPHA, function () use ($pdf, $left, $baseline, $mark): void {
            $pdf->Text($left, $baseline, $mark);
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Letter\Support;

use Closure;
use setasign\Fpdi\Fpdi;
use UnexpectedValueException;

final class DraftMarkPdf extends Fpdi
{
    /** @var list<float> */
    private array $alphas = [];

    /** @var array<int, int> */
    private array $alphaObjects = [];

    /**
     * @param  Closure(): void  $draw
     */
    public function drawRotated(float $angle, float $x, float $y, float $alpha, Closure $draw): void
    {
        $radians = deg2rad($angle);
        $cos = cos($radians);
        $sin = sin($radians);
        $scale = $this->number($this->k);
        $centerX = $x * $scale;
        $centerY = ($this->number($this->h) - $y) * $scale;

        $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $cos, $sin, -$sin, $cos, $centerX, $centerY, -$centerX, -$centerY));
        $this->_out(sprintf('/GS%d gs', $this->alphaState($alpha)));
        $draw();
        $this->_out('Q');
    }

    public function number(mixed $value): float
    {
        throw_if(! is_int($value) && ! is_float($value), UnexpectedValueException::class, 'FPDF gave a value that is not a number.');

        return $value;
    }

    protected function _putresources(): void
    {
        collect($this->alphas)->each(function (float $alpha, int $index): void {
            $this->_newobj();
            $this->alphaObjects[$index + 1] = $this->objectNumber();
            $this->_put(sprintf('<</Type /ExtGState /ca %.3F /CA %.3F /BM /Normal>>', $alpha, $alpha));
            $this->_put('endobj');
        });

        parent::_putresources();
    }

    protected function _putresourcedict(): void
    {
        parent::_putresourcedict();

        $this->_put('/ExtGState <<');
        collect($this->alphaObjects)->each(fn (int $object, int $state) => $this->_put("/GS{$state} {$object} 0 R"));
        $this->_put('>>');
    }

    private function objectNumber(): int
    {
        throw_unless(is_int($this->n), UnexpectedValueException::class, 'FPDF gave an object number that is not an integer.');

        return $this->n;
    }

    private function alphaState(float $alpha): int
    {
        $index = collect($this->alphas)->search($alpha, true);

        if ($index !== false) {
            return $index + 1;
        }

        $this->alphas[] = $alpha;
        $this->setMinPdfVersion('1.4');

        return count($this->alphas);
    }
}

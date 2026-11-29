<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Exceptions;

use RuntimeException;
use Throwable;

class WordConversionFailed extends RuntimeException
{
    public static function make(string $engine, string $reason, ?Throwable $previous = null): self
    {
        return new self("The {$engine} engine could not convert the Word documents to a PDF: {$reason}", previous: $previous);
    }
}

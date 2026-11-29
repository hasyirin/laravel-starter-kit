<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Support;

final readonly class RawXml
{
    public function __construct(public string $xml) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Contracts;

use SensitiveParameter;

interface WordEngine
{
    /**
     * @param  list<string>  $documents
     */
    public function pdf(#[SensitiveParameter] array $documents): string;
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Contracts;

interface WordEngine
{
    /**
     * @param  list<string>  $documents
     */
    public function pdf(array $documents): string;
}

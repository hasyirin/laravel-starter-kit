<?php

declare(strict_types=1);

namespace App\Domain\Shared\Word\Support;

use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\TemplateProcessor;
use Throwable;

final class WordTemplateProcessor extends TemplateProcessor
{
    public function __construct(string $documentTemplate)
    {
        try {
            parent::__construct($documentTemplate);
        } catch (Throwable $throwable) {
            File::delete($this->tempDocumentFilename);

            throw $throwable;
        }
    }

    public function hasMainPart(): bool
    {
        return $this->zip()->locateName($this->getMainPartName()) !== false;
    }

    /**
     * @return list<string>
     */
    public function places(): array
    {
        return array_values(collect([$this->tempDocumentMainPart, ...$this->tempDocumentHeaders, ...$this->tempDocumentFooters])
            ->flatMap(fn (string $part): array => $this->getVariablesForPart($part))
            ->all());
    }
}

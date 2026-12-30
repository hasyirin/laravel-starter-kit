<?php

declare(strict_types=1);

namespace Tests\Fixtures\Word;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

final class ReservedPlacesTemplate
{
    public function write(string $path, string $title): void
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();

        collect([
            $title,
            'Our reference: ${referenceNumber}',
            'Date: ${date}',
            '${computerSigned}',
            'No signature is required.',
            '${/computerSigned}',
            '${handSigned}',
            'Signature: ',
            '${/handSigned}',
            '${signerName}',
            '${carbonCopy}',
            '- ${carbonCopy.name}',
            '${/carbonCopy}',
        ])->each(fn (string $paragraph) => $section->addText($paragraph));

        IOFactory::createWriter($phpWord, 'Word2007')->save($path);
    }
}

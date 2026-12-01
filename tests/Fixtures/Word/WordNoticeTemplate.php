<?php

declare(strict_types=1);

namespace Tests\Fixtures\Word;

use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

final class WordNoticeTemplate
{
    public function write(string $path): void
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection(['pageSizeW' => 11906, 'pageSizeH' => 16838]);

        $header = $section->addHeader();
        $header->addText('Example Organization', ['bold' => true, 'size' => 14]);
        $header->addText('1 Example Road, 50000 Kuala Lumpur');

        $this->paragraphs($section, [
            'Our reference: ${referenceNumber}',
            'Date: ${date}',
            '${organizationName}',
            '${address}',
            '${crest:60:60}',
        ]);

        $section->addText('Notice', ['bold' => true]);

        $this->paragraphs($section, [
            'Status: ${status}',
            'Issued on: ${issuedOn}',
            'Fee: RM ${fee}',
            'Urgent: ${urgent}',
            'Conditions:',
            '${conditions}',
            '- ${conditions.item}',
            '${/conditions}',
        ]);

        $table = $section->addTable(['borderSize' => 6]);
        $table->addRow();
        $table->addCell(6000)->addText('Item', ['bold' => true]);
        $table->addCell(3000)->addText('Amount (RM)', ['bold' => true]);
        $table->addRow();
        $table->addCell(6000)->addText('${items.name}');
        $table->addCell(3000)->addText('${items.amount}');

        $this->paragraphs($section, [
            '${works}',
            'Contractor: ${works.contractor}',
            '${/works}',
            'Remark: ${extra.remark}',
            '${extra.stamp:80:80}',
            '${computerSigned}',
            'This letter is computer generated. No signature is required.',
            '${/computerSigned}',
            '${handSigned}',
            'Signature: ____________________',
            '${/handSigned}',
            '${signerName}',
            '${signerPosition}',
            '${carbonCopies}',
            'Copy to:',
            '${carbonCopy}',
            '- ${carbonCopy.name}',
            '${/carbonCopy}',
            '${/carbonCopies}',
        ]);

        IOFactory::createWriter($phpWord, 'Word2007')->save($path);
    }

    /**
     * @param  list<string>  $paragraphs
     */
    private function paragraphs(Section $section, array $paragraphs): void
    {
        collect($paragraphs)->each(fn (string $paragraph) => $section->addText($paragraph));
    }
}

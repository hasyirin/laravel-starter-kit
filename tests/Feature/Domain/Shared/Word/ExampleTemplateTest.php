<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use PhpOffice\PhpWord\TemplateProcessor;

test('the example Word template embeds its fonts', function (): void {
    $zip = new ZipArchive;

    expect($zip->open(base_path('tests/Fixtures/Word/example.docx'), ZipArchive::RDONLY))->toBeTrue();

    try {
        $entries = collect(range(0, $zip->numFiles - 1))->map(fn (int $index): string => (string) $zip->getNameIndex($index));

        $fontTable = new DOMXPath(exampleTemplateXml('word/fontTable.xml', $zip));
        $fontTable->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $fontTable->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $relationships = new DOMXPath(exampleTemplateXml('word/_rels/fontTable.xml.rels', $zip));
        $relationships->registerNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $ids = collect(iterator_to_array($fontTable->query('//w:font[@w:name="Inter"]/*[self::w:embedRegular or self::w:embedBold or self::w:embedItalic or self::w:embedBoldItalic]/@r:id')))
            ->map(fn (DOMAttr $id): string => $id->value);

        expect($entries->filter(fn (string $entry): bool => str($entry)->is('word/fonts/*.odttf')))->not->toBeEmpty()
            ->and($ids)->not->toBeEmpty('The Inter font in word/fontTable.xml has no embedded font.');

        $ids->each(function (string $id) use ($relationships, $entries): void {
            $target = $relationships->evaluate("string(//rel:Relationship[@Id='{$id}']/@Target)");

            expect($target)->not->toBe('', "word/_rels/fontTable.xml.rels has no relationship {$id}.")
                ->and($entries)->toContain("word/{$target}");
        });
    } finally {
        $zip->close();
    }
});

test('the example Word template has every place the docs use', function (): void {
    $processor = new TemplateProcessor(base_path('tests/Fixtures/Word/example.docx'));
    $places = $processor->getVariables();
    $processor->zip()->close();
    File::delete($processor->getTempDocumentFilename());

    expect($places)->toEqualCanonicalizing(['title', 'body', 'item', 'amount', 'note', '/note', 'text', 'crest:60:60']);
});

function exampleTemplateXml(string $entry, ZipArchive $zip): DOMDocument
{
    $document = new DOMDocument;

    expect($document->loadXML((string) $zip->getFromName($entry)))->toBeTrue("{$entry} is not XML.");

    return $document;
}

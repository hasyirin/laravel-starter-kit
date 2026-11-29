<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\WordFile;

const WORD_FILE_CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

test('the file name keeps the separators of the name and falls back when the slug is empty', function (?string $name, string $expected): void {
    expect(WordFile::named($name, 'document-7', 'content')->name)->toBe($expected);
})->with([
    'slashes' => ['PO/2026/0007', 'po-2026-0007.docx'],
    'backslashes' => ['PO\\2026\\0007', 'po-2026-0007.docx'],
    'symbols only' => ['///', 'document-7.docx'],
    'no name' => [null, 'document-7.docx'],
]);

test('a download is a Word file attachment', function (): void {
    $response = WordFile::named('purchase-order', 'document-7', 'content')->download();

    expect($response->headers->get('Content-Type'))->toBe(WORD_FILE_CONTENT_TYPE)
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=purchase-order.docx');
});

test('an inline response is a Word file shown in the browser', function (): void {
    $response = WordFile::named('purchase-order', 'document-7', 'content')->inline();

    expect($response->headers->get('Content-Type'))->toBe(WORD_FILE_CONTENT_TYPE)
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename="purchase-order.docx"')
        ->and($response->getContent())->toBe('content');
});

<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Support\PdfFile;

const PDF_FILE_CONTENT_TYPE = 'application/pdf';

test('the file name keeps the separators of the name and falls back when the slug is empty', function (?string $name, string $expected): void {
    expect(PdfFile::named($name, 'document-7', 'content')->name)->toBe($expected);
})->with([
    'slashes' => ['PO/2026/0007', 'po-2026-0007.pdf'],
    'backslashes' => ['PO\\2026\\0007', 'po-2026-0007.pdf'],
    'symbols only' => ['///', 'document-7.pdf'],
    'no name' => [null, 'document-7.pdf'],
]);

test('a download is a PDF file attachment', function (): void {
    $response = PdfFile::named('purchase-order', 'document-7', 'content')->download();

    expect($response->headers->get('Content-Type'))->toBe(PDF_FILE_CONTENT_TYPE)
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename=purchase-order.pdf');
});

test('an inline response is a PDF file shown in the browser', function (): void {
    $response = PdfFile::named('purchase-order', 'document-7', 'content')->inline();

    expect($response->headers->get('Content-Type'))->toBe(PDF_FILE_CONTENT_TYPE)
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename="purchase-order.pdf"')
        ->and($response->getContent())->toBe('content');
});

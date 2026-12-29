<?php

declare(strict_types=1);

use Dom\HTMLDocument;
use Illuminate\View\ViewException;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\DocumentsHost;

test('a file upload puts the upload component under a label row that shows the error of its property', function (): void {
    $view = $this->withViewErrors(['documents' => 'Add at least one document.'])->blade('<x-file-upload label="Documents" wire:model="documents" rules="mimes:pdf|max:1024" multiple required />');

    $document = HTMLDocument::createFromString((string) $view, LIBXML_NOERROR);
    $upload = $document->querySelector('[data-flux-field] > [wire\:id] ui-file-upload');

    expect($upload?->hasAttribute('multiple'))->toBeTrue()
        ->and($upload?->getAttribute('accept'))->toBe('.pdf')
        ->and($document->querySelector('[data-input-label] > span[aria-hidden="true"]')?->textContent)->toBe('*');
    $view->assertSeeInOrder(['Documents', 'Drop files here or click to browse', 'PDF up to 1 MB', 'Add at least one document.']);
});

test('the upload component starts with the items of the property it is bound to', function (): void {
    $component = Livewire::test(DocumentsHost::class);

    $component->assertSeeHtml('contract.pdf')
        ->assertSeeHtml('aria-label="Download contract.pdf"');
});

test('a file upload passes sortable to the upload component', function (): void {
    $component = Livewire::test(DocumentsHost::class, ['sortable' => false]);

    $component->assertSeeHtml('contract.pdf')
        ->assertDontSeeHtml('wire:sort');
});

test('a file upload needs wire:model', function (): void {
    expect(fn () => $this->blade('<x-file-upload label="Documents" :rules="[\'mimes:pdf\']" />'))->toThrow(ViewException::class, 'x-file-upload needs wire:model.');
});

test('a file upload passes grid to the upload component', function (): void {
    $document = HTMLDocument::createFromString(Livewire::test(DocumentsHost::class, ['grid' => true])->html(), LIBXML_NOERROR);

    expect($document->querySelector('[data-file-grid] [wire\:key="contract"]'))->not->toBeNull();
});

test('a file upload gives a text label to the upload component, and no label for HTML or a slot', function (string $blade, ?string $label): void {
    $document = HTMLDocument::createFromString((string) $this->blade($blade), LIBXML_NOERROR);
    $snapshot = json_decode((string) $document->querySelector('[wire\:snapshot]')?->getAttribute('wire:snapshot'), true);

    expect($snapshot['data'])->toHaveKey('label', $label);
})->with([
    'a text label' => ['<x-file-upload label="Supporting document" wire:model="documents" rules="mimes:pdf" />', 'Supporting document'],
    'an HTML label' => ['<x-file-upload :label="new \Illuminate\Support\HtmlString(\'<b>Supporting document</b>\')" wire:model="documents" rules="mimes:pdf" />', null],
    'a label slot' => ['<x-file-upload wire:model="documents" rules="mimes:pdf"><x-slot:label>Supporting document</x-slot:label></x-file-upload>', null],
    'no label' => ['<x-file-upload wire:model="documents" rules="mimes:pdf" />', null],
]);

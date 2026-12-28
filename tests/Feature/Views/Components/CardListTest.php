<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\View\ViewException;

function cardListDocument(string $blade): HTMLDocument
{
    return HTMLDocument::createFromString((string) test()->blade($blade), LIBXML_NOERROR);
}

test('the list is a ul with role list, and each item is an li', function (): void {
    $document = cardListDocument('<x-card-list><x-card-list.item>First</x-card-list.item><x-card-list.item>Second</x-card-list.item></x-card-list>');

    $items = $document->querySelectorAll('[data-card-list] ul[role="list"][data-card-list-items] > li');

    expect($items->length)->toBe(2)
        ->and(array_map(fn (Element $item): string => trim($item->textContent), iterator_to_array($items)))->toBe(['First', 'Second']);
});

test('the list renders no view, so CSS picks the default', function (): void {
    $document = cardListDocument('<x-card-list><x-card-list.item>First</x-card-list.item></x-card-list>');

    expect($document->querySelector('[data-card-list]')?->hasAttribute('data-view'))->toBeFalse()
        ->and($document->querySelector('[data-card-list]')?->getAttribute('x-bind:data-view'))->toBe('choice');
});

test('an empty list shows the empty text of records, with no ul and no switch', function (): void {
    $document = cardListDocument('<x-card-list><x-slot:filters><input type="search" data-test="search" /></x-slot:filters><!--[if BLOCK]><![endif]--><!--[if ENDBLOCK]><![endif]--></x-card-list>');

    expect($document->querySelector('ul'))->toBeNull()
        ->and($document->querySelector('[role="group"]'))->toBeNull()
        ->and($document->querySelector('[data-test="search"]'))->not->toBeNull()
        ->and(trim($document->querySelector('[data-card-list-empty]')?->textContent ?? ''))->toBe(__('common/records.none'));
});

test('an empty list shows the empty slot in place of the empty text', function (): void {
    $document = cardListDocument('<x-card-list><x-slot:empty>No permits yet.</x-slot:empty></x-card-list>');

    expect(trim($document->querySelector('[data-card-list-empty]')?->textContent ?? ''))->toBe('No permits yet.')
        ->and($document->querySelector('ul'))->toBeNull();
});

test('the footer shows only with has more, and it calls the method in load more', function (): void {
    $without = cardListDocument('<x-card-list><x-card-list.item>First</x-card-list.item></x-card-list>');
    $default = cardListDocument('<x-card-list has-more><x-card-list.item>First</x-card-list.item></x-card-list>');
    $named = cardListDocument('<x-card-list has-more load-more="showMore"><x-card-list.item>First</x-card-list.item></x-card-list>');

    expect($without->querySelector('[data-card-list-more]'))->toBeNull()
        ->and($default->querySelector('[data-card-list-more] button')?->getAttribute('wire:click'))->toBe('loadMore')
        ->and(trim($default->querySelector('[data-card-list-more] button')?->textContent ?? ''))->toBe(__('common/lists.more'))
        ->and($named->querySelector('[data-card-list-more] button')?->getAttribute('wire:click'))->toBe('showMore');
});

test('the switch is a labelled group of two labelled buttons', function (): void {
    $document = cardListDocument('<x-card-list><x-card-list.item>First</x-card-list.item></x-card-list>');

    $buttons = $document->querySelectorAll('[role="group"] > button[type="button"]');

    expect($document->querySelector('[role="group"]')?->getAttribute('aria-label'))->toBe(__('common/lists.view'))
        ->and(array_map(fn (Element $button): ?string => $button->getAttribute('aria-label'), iterator_to_array($buttons)))->toBe([__('common/lists.grid'), __('common/lists.rows')])
        ->and(array_map(fn (Element $button): ?string => $button->getAttribute('x-bind:aria-pressed'), iterator_to_array($buttons)))->toBe(["pressed('grid')", "pressed('rows')"]);
});

test('the status region is always present', function (string $blade): void {
    $status = cardListDocument($blade)->querySelector('[data-card-list] [role="status"][data-card-list-status]');

    expect($status)->not->toBeNull()
        ->and($status?->getAttribute('data-loaded'))->toBe(__('common/lists.loaded'))
        ->and(trim($status?->textContent ?? ''))->toBeEmpty();
})->with([
    'with items' => '<x-card-list><x-card-list.item>First</x-card-list.item></x-card-list>',
    'empty' => '<x-card-list />',
]);

test('label names the list', function (): void {
    $labelled = cardListDocument('<x-card-list label="Permits"><x-card-list.item>First</x-card-list.item></x-card-list>');
    $unlabelled = cardListDocument('<x-card-list><x-card-list.item>First</x-card-list.item></x-card-list>');

    expect($labelled->querySelector('ul')?->getAttribute('aria-label'))->toBe('Permits')
        ->and($unlabelled->querySelector('ul')?->hasAttribute('aria-label'))->toBeFalse();
});

test('the widths of the details and the actions columns are CSS variables on the root', function (): void {
    $default = cardListDocument('<x-card-list><x-card-list.item>First</x-card-list.item></x-card-list>');
    $custom = cardListDocument('<x-card-list details-width="12rem" actions-width="8rem" style="color: red"><x-card-list.item>First</x-card-list.item></x-card-list>');

    expect($default->querySelector('[data-card-list]')?->getAttribute('style'))->toContain('--card-list-details: 16rem')->toContain('--card-list-actions: 10rem')
        ->and($custom->querySelector('[data-card-list]')?->getAttribute('style'))->toContain('--card-list-details: 12rem')->toContain('--card-list-actions: 8rem')->toContain('color: red');
});

test('a list rejects an x-data of its own', function (): void {
    expect(fn () => $this->blade('<x-card-list x-data="{ open: false }"><x-card-list.item>First</x-card-list.item></x-card-list>'))
        ->toThrow(ViewException::class, 'A card list has its own x-data.');
});

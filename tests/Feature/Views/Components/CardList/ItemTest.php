<?php

declare(strict_types=1);

use Dom\Element;
use Dom\HTMLDocument;

function cardListItemElement(string $blade): Element
{
    $document = HTMLDocument::createFromString((string) test()->blade("<ul>{$blade}</ul>"), LIBXML_NOERROR);

    return $document->querySelector('ul > li');
}

test('an item is a focusable li that takes the other attributes', function (): void {
    $item = cardListItemElement('<x-card-list.item wire:key="permit-1" class="custom">Body</x-card-list.item>');

    expect($item->getAttribute('tabindex'))->toBe('-1')
        ->and($item->getAttribute('wire:key'))->toBe('permit-1')
        ->and($item->classList->contains('custom'))->toBeTrue();
});

test('an item puts the header first, then the details, then the action and the menu', function (): void {
    $item = cardListItemElement(<<<'BLADE'
        <x-card-list.item>
            <x-slot:checkbox><input type="checkbox" aria-label="Select" /></x-slot:checkbox>
            <x-slot:title>Food stall</x-slot:title>
            <x-slot:badges><span>Approved</span></x-slot:badges>
            12 Jalan Ampang
            <x-slot:details>Expires 31 Dec 2027</x-slot:details>
            <x-slot:action><button type="button">Renew</button></x-slot:action>
            <x-slot:menu><button type="button">More</button></x-slot:menu>
        </x-card-list.item>
        BLADE);

    $parts = array_map(fn (Element $part): string => (string) collect(['header', 'details', 'actions'])->first(fn (string $name): bool => $part->hasAttribute("data-card-list-{$name}")), iterator_to_array($item->children));

    expect($parts)->toBe(['header', 'details', 'actions'])
        ->and($item->querySelector('[data-card-list-header] > [data-card-list-checkbox] input'))->not->toBeNull()
        ->and(trim($item->querySelector('[data-card-list-header] p[data-card-list-title]')?->textContent ?? ''))->toBe('Food stall')
        ->and(trim($item->querySelector('[data-card-list-header] [data-card-list-badges]')?->textContent ?? ''))->toBe('Approved')
        ->and(trim($item->querySelector('[data-card-list-header] [data-card-list-body]')?->textContent ?? ''))->toBe('12 Jalan Ampang')
        ->and(trim($item->querySelector('[data-card-list-details]')?->textContent ?? ''))->toBe('Expires 31 Dec 2027')
        ->and($item->querySelector('[data-card-list-actions] > [data-card-list-action] + [data-card-list-menu]'))->not->toBeNull();
});

test('a slot that is not passed renders no wrapper', function (): void {
    $item = cardListItemElement('<x-card-list.item><x-slot:title>Food stall</x-slot:title></x-card-list.item>');

    expect($item->querySelector('[data-card-list-title]'))->not->toBeNull()
        ->and($item->querySelector('[data-card-list-checkbox], [data-card-list-badges], [data-card-list-body], [data-card-list-details], [data-card-list-actions], [data-card-list-action], [data-card-list-menu]'))->toBeNull();
});

test('a passed empty slot keeps its wrapper', function (): void {
    $item = cardListItemElement('<x-card-list.item><x-slot:title>Food stall</x-slot:title><x-slot:details></x-slot:details><x-slot:action>Renew</x-slot:action><x-slot:menu></x-slot:menu></x-card-list.item>');

    expect($item->querySelector('[data-card-list-details]'))->not->toBeNull()
        ->and($item->querySelector('[data-card-list-actions] > [data-card-list-menu]'))->not->toBeNull();
});

test('an item with only a menu still renders the actions column', function (): void {
    $item = cardListItemElement('<x-card-list.item><x-slot:title>Food stall</x-slot:title><x-slot:menu>More</x-slot:menu></x-card-list.item>');

    expect($item->querySelector('[data-card-list-actions] > [data-card-list-menu]:only-child'))->not->toBeNull();
});

test('a default slot that holds only the markers of a false Livewire condition renders no body', function (): void {
    $item = cardListItemElement('<x-card-list.item><x-slot:title>Food stall</x-slot:title><!--[if BLOCK]><![endif]--><!--[if ENDBLOCK]><![endif]--></x-card-list.item>');

    expect($item->querySelector('[data-card-list-body]'))->toBeNull();
});

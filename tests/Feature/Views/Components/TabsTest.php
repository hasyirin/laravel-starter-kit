<?php

declare(strict_types=1);

use App\Livewire\Components\Tab;
use Dom\Element;
use Dom\HTMLDocument;

beforeEach(function (): void {
    $this->tabs = [
        Tab::make('profile')->label('Profile')->icon('user')->url('https://example.test/settings?search=bob')->markDefault(),
        Tab::make('billing')->label('Billing')->badge('3')->badgeColor('red')->tooltip('Invoices and plans')->url('https://example.test/settings?search=bob&tab=billing'),
        Tab::make('audit')->label('Audit')->disabled(true)->tooltip('Shown to all', disabled: 'Ask a system administrator')->url('https://example.test/settings?search=bob&tab=audit'),
    ];
});

test('a tab bar renders one item per tab with its label, its href, and its slug', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" aria-label="Settings" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    $items = $document->querySelectorAll('[data-flux-tabs] [data-flux-tab][data-tab]');

    expect($items->length)->toBe(3)
        ->and(array_map(fn (Element $item): string => (string) str($item->textContent)->squish(), iterator_to_array($items)))->toBe(['Profile', 'Billing 3', 'Audit'])
        ->and($document->querySelector('[data-tab="profile"]')?->getAttribute('href'))->toBe('https://example.test/settings?search=bob')
        ->and($document->querySelector('[data-tab="billing"]')?->getAttribute('href'))->toBe('https://example.test/settings?search=bob&tab=billing')
        ->and($document->querySelector('[data-flux-tabs]')?->getAttribute('aria-label'))->toBe('Settings')
        ->and($document->querySelector('[data-flux-tabs]')?->getAttribute('data-tabs-key'))->toBe('tab')
        ->and($document->querySelector('[data-flux-tabs]')?->getAttribute('data-tabs-default'))->toBe('profile');
});

test('a tab bar shows the icon and the badge of a tab', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    $badge = $document->querySelector('[data-tab="billing"] [data-flux-badge]');

    expect($document->querySelector('[data-tab="profile"] svg'))->not->toBeNull()
        ->and(trim($badge?->textContent ?? ''))->toBe('3')
        ->and($badge?->getAttribute('class'))->toContain('red');
});

test('a tab bar marks the current tab only', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[1]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    expect($document->querySelector('[data-tab="billing"]')?->hasAttribute('data-selected'))->toBeTrue()
        ->and($document->querySelectorAll('[data-tab][data-selected]')->length)->toBe(1)
        ->and(array_map(fn (Element $item): ?string => $item->getAttribute('aria-selected'), iterator_to_array($document->querySelectorAll('[data-tab]'))))->toBe(['false', 'true', 'false']);
});

test('a disabled tab in a tab bar has no href and is greyed out', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    $audit = $document->querySelector('[data-tab="audit"]');

    expect($audit?->hasAttribute('href'))->toBeFalse()
        ->and($audit?->localName)->toBe('div')
        ->and($audit?->getAttribute('aria-disabled'))->toBe('true')
        ->and($audit?->classList->contains('opacity-50'))->toBeTrue()
        ->and($audit?->classList->contains('cursor-default'))->toBeTrue()
        ->and($audit?->classList->contains('pointer-events-none'))->toBeFalse()
        ->and($document->querySelector('[data-tab="profile"]')?->classList->contains('opacity-50'))->toBeFalse();
});

test('a tooltip wraps a tab in a tab bar only when the tab has tooltip text, and a disabled tab shows its disabled text', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-tooltip] > [data-tab="profile"]'))->toBeNull()
        ->and(trim($document->querySelector('[data-flux-tooltip]:has(> [data-tab="billing"]) [data-flux-tooltip-content]')?->textContent ?? ''))->toBe('Invoices and plans')
        ->and(trim($document->querySelector('[data-flux-tooltip]:has(> [data-tab="audit"]) [data-flux-tooltip-content]')?->textContent ?? ''))->toBe('Ask a system administrator');
});

test('the default slug of a tab bar comes from the tab marked as default, and the query key reaches the Alpine behavior', function (): void {
    $tabs = [
        Tab::make('audit')->url('https://example.test/settings?section=audit'),
        Tab::make('profile')->url('https://example.test/settings')->markDefault(),
    ];

    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[1]" query-as="section" />', ['tabs' => $tabs]), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-tabs]')?->getAttribute('data-tabs-key'))->toBe('section')
        ->and($document->querySelector('[data-flux-tabs]')?->getAttribute('data-tabs-default'))->toBe('profile');
});

test('the key of each tab in a tab bar sits on the direct child of the loop', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    $billing = $document->querySelector('[data-tab="billing"]');

    expect($document->querySelector('[data-tab="profile"]')?->getAttribute('wire:key'))->toBe('tab-profile')
        ->and($billing?->hasAttribute('wire:key'))->toBeFalse()
        ->and($billing?->parentElement?->getAttribute('wire:key'))->toBe('tab-billing');
});

test('the tabs of a tab bar sit in one stable wrapper inside the Flux root', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    $root = $document->querySelector('[data-flux-tabs]');
    $wrapper = $root?->firstElementChild;

    expect($root?->childElementCount)->toBe(1)
        ->and($wrapper?->localName)->toBe('div')
        ->and($wrapper?->getAttribute('class'))->toBe('contents')
        ->and($wrapper?->querySelectorAll('[data-tab]')->length)->toBe(3);
});

test('other attributes reach the Flux root of a tab bar', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" variant="segmented" class="mt-6" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-tabs]')?->classList->contains('mt-6'))->toBeTrue()
        ->and($document->querySelector('[data-flux-tabs]')?->classList->contains('inline-flex'))->toBeTrue();
});

test('a tab bar sits in a scroll area with a fade', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]), LIBXML_NOERROR);

    $area = $document->querySelector('ui-tabs-scroll-area');

    expect($area?->querySelector('[data-flux-tabs]'))->not->toBeNull()
        ->and($area?->classList->contains('overflow-auto'))->toBeTrue()
        ->and($area?->getAttribute('class'))->toContain('mask-r-from-');
});

test('only a segmented tab bar sits in a wrapper as wide as its tabs', function (?string $variant, bool $fitted): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" :variant="$variant" />', ['tabs' => $this->tabs, 'variant' => $variant]), LIBXML_NOERROR);

    expect($document->querySelector('.w-fit.max-w-full ui-tabs-scroll-area') instanceof Element)->toBe($fitted);
})->with([
    'underline' => [null, false],
    'segmented' => ['segmented', true],
    'pills' => ['pills', false],
]);

test('no tab in a tab bar uses wire:navigate', function (): void {
    expect((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $this->tabs]))->not->toContain('wire:navigate');
});

test('a tab bar without tabs renders nothing', function (): void {
    expect(trim((string) $this->blade('<x-tabs :tabs="[]" :current-tab="null" />')))->toBeEmpty();
});

test('a tab bar shows a dot with its color and its text on the tab that has one', function (): void {
    $tabs = [
        Tab::make('notes')->label('Notes')->dot('Needs action', 'red'),
        Tab::make('profile')->label('Profile'),
    ];

    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $tabs]), LIBXML_NOERROR);

    $dot = $document->querySelector('[data-tab="notes"] [data-tab-dot]');

    expect($document->querySelectorAll('[data-tab-dot]')->length)->toBe(1)
        ->and($dot?->getAttribute('aria-hidden'))->toBe('true')
        ->and($dot?->classList->contains('bg-red-600'))->toBeTrue()
        ->and($dot?->classList->contains('dark:bg-red-400'))->toBeTrue()
        ->and($document->querySelector('[data-tab="notes"] .sr-only')?->textContent)->toBe('Needs action')
        ->and((string) str($document->querySelector('[data-tab="notes"]')?->textContent)->squish())->toBe('Notes Needs action')
        ->and($document->querySelector('[data-tab="profile"] .sr-only'))->toBeNull();
});

test('a tab bar shows the dot of a tab before its badge', function (): void {
    $tabs = [Tab::make('notes')->label('Notes')->badge('3')->dot('Needs action', 'red')];

    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $tabs]), LIBXML_NOERROR);

    expect($document->querySelectorAll('[data-tab="notes"] [data-tab-dot]')->length)->toBe(1)
        ->and((string) str($document->querySelector('[data-tab="notes"]')?->textContent)->squish())->toBe('Notes Needs action 3');
});

test('a tab bar shows a gray dot when the color is missing or unknown', function (?string $color): void {
    $tabs = [Tab::make('notes')->dot('Needs action', $color)];

    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $tabs]), LIBXML_NOERROR);

    $dot = $document->querySelector('[data-tab-dot]');

    expect($dot?->classList->contains('bg-zinc-500'))->toBeTrue()
        ->and($dot?->classList->contains('dark:bg-zinc-400'))->toBeTrue();
})->with([null, 'magenta']);

test('a tab bar escapes the text of a dot', function (): void {
    $tabs = [Tab::make('notes')->dot('<b>Needs action</b>')];

    expect((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $tabs]))
        ->toContain('&lt;b&gt;Needs action&lt;/b&gt;')
        ->not->toContain('<b>Needs action</b>');
});

test('a tab bar rings the dot of the open tab through the attribute of the tab', function (): void {
    $tabs = [Tab::make('notes')->dot('Needs action', 'red')];

    $document = HTMLDocument::createFromString((string) $this->blade('<x-tabs :tabs="$tabs" :current-tab="$tabs[0]" />', ['tabs' => $tabs]), LIBXML_NOERROR);

    $dot = $document->querySelector('[data-tab="notes"][data-selected] [data-tab-dot]');

    expect($dot?->classList->contains('[[data-tab][data-selected]_&]:ring-2'))->toBeTrue()
        ->and($dot?->classList->contains('[[data-tab][data-selected]_&]:ring-white'))->toBeTrue()
        ->and($dot?->classList->contains('dark:[[data-tab][data-selected]_&]:ring-neutral-900'))->toBeTrue();
});

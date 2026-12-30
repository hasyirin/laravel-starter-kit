<?php

declare(strict_types=1);

use Dom\HTMLDocument;
use Illuminate\View\ViewException;

test('a card puts the heading, the subheading, and the actions in the header, the slot in the body, and the footer last', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade(
        '<x-card heading="Profile" subheading="Other users see this."><x-slot:actions><button type="button" data-test="edit">Edit</button></x-slot:actions><p data-test="content">Content</p><x-slot:footer>Saved.</x-slot:footer></x-card>',
    ), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card] > [data-flux-card-header] + [data-flux-card-body] + [data-flux-card-footer]'))->not->toBeNull()
        ->and(trim($document->querySelector('[data-flux-card-header] > [data-flux-card-heading]')?->textContent ?? ''))->toBe('Profile')
        ->and(trim($document->querySelector('[data-flux-card-header] > [data-flux-card-subheading]')?->textContent ?? ''))->toBe('Other users see this.')
        ->and($document->querySelector('[data-flux-card-header] > [data-flux-card-actions] > [data-test="edit"]'))->not->toBeNull()
        ->and($document->querySelector('[data-flux-card-body] > [data-test="content"]'))->not->toBeNull()
        ->and(trim($document->querySelector('[data-flux-card-footer]')?->textContent ?? ''))->toBe('Saved.');
});

test('a card without a heading, a subheading, actions, or a footer renders only the body', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card><p data-test="content">Content</p></x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card] > [data-flux-card-body]:only-child > [data-test="content"]'))->not->toBeNull();
});

test('a slot that holds only the markers of a false Livewire condition renders no part', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade(
        '<x-card heading="Profile"><!--[if BLOCK]><![endif]--><!--[if ENDBLOCK]><![endif]--><x-slot:footer><!--[if BLOCK]><![endif]--><!--[if ENDBLOCK]><![endif]--></x-slot:footer></x-card>',
    ), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card] > [data-flux-card-header]:only-child'))->not->toBeNull();
});

test('a part bound to false renders nothing', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card heading="Profile" :footer="false">Content</x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card-footer]'))->toBeNull();
});

test('a card without a heading still renders a header for its subheading and actions', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade(
        '<x-card subheading="Other users see this."><x-slot:actions><button type="button" data-test="edit">Edit</button></x-slot:actions>Content</x-card>',
    ), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card-header] > [data-flux-card-heading]'))->toBeNull()
        ->and($document->querySelector('[data-flux-card-header] > [data-flux-card-subheading] + [data-flux-card-actions] > [data-test="edit"]'))->not->toBeNull();
});

test('the attributes of a slot reach its Flux part', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade(
        '<x-card><x-slot:heading level="2">Profile</x-slot:heading><x-slot:subheading class="max-w-prose">Other users see this.</x-slot:subheading><x-slot:actions class="gap-1">Edit</x-slot:actions>Content<x-slot:footer class="justify-end">Save</x-slot:footer></x-card>',
    ), LIBXML_NOERROR);

    expect($document->querySelector('h2[data-flux-card-heading]'))->not->toBeNull()
        ->and($document->querySelector('[data-flux-card-subheading]')?->classList->contains('max-w-prose'))->toBeTrue()
        ->and($document->querySelector('[data-flux-card-actions]')?->classList->contains('gap-1'))->toBeTrue()
        ->and($document->querySelector('[data-flux-card-footer]')?->classList->contains('justify-end'))->toBeTrue();
});

test('body-class reaches the body, and class stays on the card', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card class="mt-6" body-class="grid gap-6">Content</x-card>'), LIBXML_NOERROR);

    $card = $document->querySelector('[data-flux-card]');
    $body = $document->querySelector('[data-flux-card-body]');

    expect([$card?->classList->contains('mt-6'), $card?->classList->contains('grid')])->toBe([true, false])
        ->and([$body?->classList->contains('grid'), $body?->classList->contains('mt-6')])->toBe([true, false]);
});

test('the Flux card props reach the card', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card variant="muted" body="divided" size="sm">Content</x-card>'), LIBXML_NOERROR);

    $card = $document->querySelector('[data-flux-card]');

    expect([$card?->getAttribute('data-flux-card-variant'), $card?->getAttribute('data-flux-card-body-variant'), $card?->getAttribute('data-flux-card-size')])->toBe(['muted', 'divided', 'sm']);
});

test('a card is divided by default', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card heading="Profile">Content</x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->getAttribute('data-flux-card-body-variant'))->toBe('divided');
});

test('body sets another Flux body variant', function (string $body): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card heading="Profile" :$body>Content</x-card>', ['body' => $body]), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->getAttribute('data-flux-card-body-variant'))->toBe($body);
})->with(['seamless', 'separated', 'inset', 'flush']);

test('a card without accordion has no fold behavior and no toggle', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card heading="Profile">Content<x-slot:footer>Saved.</x-slot:footer></x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->hasAttribute('x-data'))->toBeFalse()
        ->and($document->querySelector('[data-flux-card-heading] button'))->toBeNull();
});

test('an accordion card puts an open toggle button in its heading', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion heading="Address"><p>Street</p><x-slot:footer>Saved.</x-slot:footer></x-card>'), LIBXML_NOERROR);

    $card = $document->querySelector('[data-flux-card]');
    $button = $document->querySelector('[data-flux-card-header] > [data-flux-card-heading] > button[data-card-toggle]');

    expect([$card?->getAttribute('x-data'), $card?->getAttribute('data-card-collapsed')])->toBe(['card', 'false'])
        ->and([trim($button?->textContent ?? ''), $button?->getAttribute('type'), $button?->getAttribute('aria-expanded')])->toBe(['Address', 'button', 'true'])
        ->and($document->querySelectorAll('[data-flux-card-body][hidden], [data-flux-card-footer][hidden]')->length)->toBe(0);
});

test('an accordion card renders the same HTML each time, so Livewire keeps its parts', function (): void {
    $template = '<x-card accordion heading="Address"><p>Street</p><x-slot:footer>Saved.</x-slot:footer></x-card>';

    expect((string) $this->blade($template))->toBe((string) $this->blade($template));
});

test('a collapsed accordion card is folded in the server HTML, where find in page can still reach its parts', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion collapsed heading="Address"><p>Street</p><x-slot:footer>Saved.</x-slot:footer></x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->getAttribute('data-card-collapsed'))->toBe('true')
        ->and($document->querySelector('[data-flux-card-heading] > button')?->getAttribute('aria-expanded'))->toBe('false')
        ->and($document->querySelectorAll('[data-flux-card-body][hidden="until-found"], [data-flux-card-footer][hidden="until-found"]')->length)->toBe(2);
});

test('a part keeps its fold through Livewire updates, because an x-bind holds its state', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion heading="Address"><p>Street</p><x-slot:footer>Saved.</x-slot:footer></x-card>'), LIBXML_NOERROR);

    foreach ($document->querySelectorAll('[data-flux-card-body], [data-flux-card-footer]') as $part) {
        expect([$part->hasAttribute('x-bind:hidden'), $part->hasAttribute('x-effect')])->toBe([true, false]);
    }
});

test('an accordion card rejects an x-data of its own', function (string $template): void {
    expect(fn () => $this->blade($template))->toThrow(ViewException::class, 'An accordion card has its own x-data.');
})->with([
    'with a heading' => ['<x-card accordion heading="Address" x-data="{ editing: false }">Street</x-card>'],
    'while its heading is empty' => ['<x-card accordion :heading="null" x-data="{ editing: false }">Street</x-card>'],
]);

test('a null x-data does not count as one of its own', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion heading="Address" :x-data="null">Street</x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->getAttribute('x-data'))->toBe('card');
});

test('an accordion card with nothing to fold renders as a plain card', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion heading="Address" />'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->hasAttribute('x-data'))->toBeFalse()
        ->and($document->querySelector('[data-card-toggle]'))->toBeNull();
});

test('a hidden footer slot renders no footer', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion heading="Address">Street<x-slot:footer :hidden="true">Save</x-slot:footer></x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card-footer]'))->toBeNull();
});

test('the fold attributes of an accordion card win over the attributes of its footer slot', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion heading="Address">Street<x-slot:footer x-bind:hidden="mine">Save</x-slot:footer></x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card-footer]')?->getAttribute('x-bind:hidden'))->not->toBe('mine');
});

test('the actions of an accordion card sit outside its toggle button', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade(
        '<x-card accordion heading="Address"><x-slot:actions><button type="button" data-test="edit">Edit</button></x-slot:actions>Street</x-card>',
    ), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card-heading] > button'))->not->toBeNull()
        ->and($document->querySelector('[data-flux-card-header] > [data-flux-card-actions] > [data-test="edit"]'))->not->toBeNull()
        ->and($document->querySelector('[data-flux-card-heading] [data-test="edit"]'))->toBeNull();
});

test('a card inside an accordion card stays plain', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade(
        '<x-card accordion heading="Addresses"><x-card heading="Home">Street</x-card></x-card>',
    ), LIBXML_NOERROR);

    expect($document->querySelectorAll('[data-flux-card-heading] > button')->length)->toBe(1)
        ->and(trim($document->querySelector('[data-flux-card-heading] > button')?->textContent ?? ''))->toBe('Addresses');
});

test('an accordion card without a heading renders as a plain card', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card accordion :heading="null" collapsed>Street</x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->hasAttribute('x-data'))->toBeFalse()
        ->and($document->querySelector('[data-flux-card-body]')?->hasAttribute('hidden'))->toBeFalse();
});

dataset('kit inputs', [
    'input' => '<x-input label="Name" wire:model="name" %s />',
    'password' => '<x-input.password label="Password" wire:model="password" %s />',
    'number' => '<x-input.number label="Age" wire:model="age" %s />',
    'date' => '<x-input.date label="Starts on" wire:model="starts_on" %s />',
    'date and time' => '<x-input.datetime label="Starts at" wire:model="starts_at" %s />',
    'time' => '<x-input.time label="Opens at" wire:model="opens_at" %s />',
    'phone' => '<x-input.phone label="Phone" wire:model="phone" %s />',
    'select' => '<x-select label="Country" wire:model="country" :options="[\'MY\' => \'Malaysia\']" %s />',
    'autocomplete' => '<x-autocomplete label="State" wire:model="state" :options="[\'Johor\']" %s />',
    'pillbox' => '<x-pillbox label="Tags" wire:model="tags" :options="[\'a\' => \'A\']" %s />',
    'checkbox' => '<x-checkbox label="Agree" wire:model="agree" %s />',
    'radio' => '<x-radio label="Plan" wire:model="plan" :options="[\'pro\' => \'Pro\']" %s />',
    'switch' => '<x-switch label="Active" wire:model="active" %s />',
    'slider' => '<x-slider label="Volume" wire:model="volume" %s />',
    'textarea' => '<x-textarea label="Notes" wire:model="notes" %s />',
    'editor' => '<x-editor label="Body" wire:model="body" %s />',
]);

function disabledElements(string $blade): int
{
    return HTMLDocument::createFromString((string) test()->blade($blade), LIBXML_NOERROR)->querySelectorAll('[disabled]:not([data-flux-card])')->length;
}

test('a disabled card disables the kit inputs inside it', function (string $input): void {
    $enabled = disabledElements(sprintf($input, ''));
    $disabled = disabledElements(sprintf($input, 'disabled'));

    expect($disabled)->toBeGreaterThan($enabled)
        ->and(disabledElements('<x-card disabled>'.sprintf($input, '').'</x-card>'))->toBe($disabled);
})->with('kit inputs');

test('an input keeps its own disabled inside a disabled card', function (string $input): void {
    expect(disabledElements('<x-card disabled>'.sprintf($input, ':disabled="false"').'</x-card>'))->toBe(disabledElements(sprintf($input, '')));
})->with('kit inputs');

test('a card that is not disabled leaves its inputs enabled', function (): void {
    expect(disabledElements('<x-card><x-input label="Name" wire:model="name" /></x-card>'))->toBe(0);
});

test('a disabled card puts no disabled attribute on its own element', function (): void {
    $document = HTMLDocument::createFromString((string) $this->blade('<x-card disabled>Street</x-card>'), LIBXML_NOERROR);

    expect($document->querySelector('[data-flux-card]')?->hasAttribute('disabled'))->toBeFalse();
});

test('a disabled card disables a file upload inside it', function (): void {
    $fileInputs = fn (string $blade): int => HTMLDocument::createFromString((string) $this->blade($blade), LIBXML_NOERROR)->querySelectorAll('input[type="file"]')->length;
    $upload = '<x-file-upload label="Documents" wire:model="documents" rules="mimes:pdf" %s />';

    expect($fileInputs(sprintf($upload, '')))->toBeGreaterThan(0)
        ->and($fileInputs(sprintf($upload, 'disabled')))->toBe(0)
        ->and($fileInputs('<x-card disabled>'.sprintf($upload, '').'</x-card>'))->toBe(0)
        ->and($fileInputs('<x-card disabled>'.sprintf($upload, ':disabled="false"').'</x-card>'))->toBeGreaterThan(0);
});

# Card

`<x-card>` builds a [Flux card](https://fluxui.dev/components/card) from slots. It puts the heading, the subheading, and the actions in the header, the default slot in the body, and the footer below. With `accordion`, the user can fold the card.

```blade
<x-card heading="Profile" subheading="Other users see your name.">
    <x-input label="Display name" wire:model="form.display_name" />
</x-card>
```

All `<flux:card>` props work on the card: `variant`, `body`, `divider`, `size`, and `highlight`.

```blade
<x-card heading="Profile" variant="muted" size="sm">
    <x-input label="Display name" wire:model="form.display_name" />
</x-card>
```

## Body

The card is divided by default: lines split the header, the body, and the footer. The kit passes `body="divided"` to the Flux card, while Flux itself defaults to `seamless`. Pass `body="seamless"` for a card without lines, such as a bar that is not a section. All other body styles of the Flux card also work, such as `separated`, `inset`, and `flush`.

```blade
<x-card heading="Profile" body="seamless">
    <x-input label="Display name" wire:model="form.display_name" />
</x-card>
```

A divided card with only a body looks the same as a seamless one in the `default` and `filled` variants. In the `muted`, `soft`, and `outline` variants, a divided card is white, so pass `body="seamless"` to keep the fill of the variant. A divided card with `class` padding, such as `p-2!`, adds that padding around the padded body. Pass `body="seamless"` to such a card, so that the class sets the whole padding.

## Heading and Subheading

`heading` and `subheading` take text. Use a slot for more, such as a level for screen readers. The attributes of a slot go to its Flux part, so `level="2"` makes the heading an `h2`.

```blade
<x-card>
    <x-slot:heading level="2" size="lg">Billing address</x-slot:heading>
    <x-slot:subheading>Invoices go to this address.</x-slot:subheading>

    <x-input label="Street" wire:model="form.street" />
</x-card>
```

## Actions

The `actions` slot puts buttons at the right end of the header. Use `size="sm"` buttons, so the header keeps its height.

```blade
<x-card heading="Team">
    <x-slot:actions>
        <flux:button size="sm" icon="plus">Member</flux:button>
    </x-slot:actions>

    <flux:text>Three people can edit this project.</flux:text>
</x-card>
```

## Footer

The `footer` slot sits below the body. Put buttons in a `<flux:card.actions>`, so they line up at the right end. Put the primary button last.

On a screen narrower than `sm`, the buttons in the footer actions stack in a column and fill the width of the footer. They keep the source order, so the primary button is at the bottom. Text before the actions moves above them. A button inside a wrapper, such as a `<form>`, a tooltip, a modal trigger, or a dropdown trigger, also fills the width. A button in a dialog, a popover, or an input keeps its own width. A button group fills the width, and only its buttons with text grow, so a square button stays square. Between text and the first button, the footer shows 8px. From `sm` up, the buttons stay at the right end. The actions in the header do not change. To change the phone layout of the footer actions, add classes with `!`, such as `max-sm:flex-row!`, because the kit rules win over plain classes.

```blade
<x-card heading="Shipping">
    <x-input label="Street" wire:model="form.shipping_street" />

    <x-slot:footer>
        <flux:text>Saved 2 minutes ago.</flux:text>

        <flux:card.actions>
            <flux:button variant="subtle">Back</flux:button>
            <flux:button variant="primary">Save</flux:button>
        </flux:card.actions>
    </x-slot:footer>
</x-card>
```

## Body Class

`class` goes to the card. `body-class` goes to the body, for example to put the fields in a grid.

```blade
<x-card heading="Address" body-class="grid gap-6 sm:grid-cols-2">
    <x-input label="City" wire:model="form.city" />
    <x-input label="Postcode" wire:model="form.postcode" />
</x-card>
```

## Accordion

`accordion` lets the user fold the body and the footer. A click anywhere on the header folds or opens the card, except a click on a link, a button, or a field. The chevron turns to show the state. The fold takes 250 ms, and it is instant when the system asks for reduced motion.

```blade
<x-card accordion body-class="grid gap-6 sm:grid-cols-2">
    <x-slot:heading level="2">Address</x-slot:heading>

    <x-slot:actions>
        <flux:button size="sm" variant="ghost" icon="map-pin">Find</flux:button>
    </x-slot:actions>

    <x-input label="City" wire:model="form.city" />
    <x-input label="Postcode" wire:model="form.postcode" />

    <x-slot:footer>
        <flux:text>Used for deliveries.</flux:text>
    </x-slot:footer>
</x-card>
```

The fold works with every `body` style of the Flux card, such as `body="seamless"`.

```blade
<x-card heading="Billing" accordion body="seamless" body-class="grid gap-6 sm:grid-cols-2">
    <x-input label="Company" wire:model="form.billing_company" />
    <x-input label="Tax number" wire:model="form.tax_number" />

    <x-slot:footer>
        <flux:card.actions>
            <flux:button variant="primary">Save</flux:button>
        </flux:card.actions>
    </x-slot:footer>
</x-card>
```

The heading holds the toggle button, which tells screen readers if the card is open. Give the heading a `level` in the heading slot, so that screen readers also list the card with the other headings. Keep buttons and links out of an accordion heading, because a button cannot hold another button. Put them in `actions`.

An accordion card needs a heading to toggle it, and a body or a footer to fold. Without them, for example with a `null` heading from the database, the card renders as a plain card.

A folded card opens by itself when something inside needs the user:

- a field that the browser rejects when the user sends the form
- a new error message from the server, after any Livewire update
- an error message after each `wire:submit` of a form around the card or inside it, also when the message is the same as before
- a modal that opens
- a match of find in page, or a link to an element inside the card

After an update that is not a submit, such as `wire:model.live` or polling, the card stays folded when its error message is the same. So the user can fold a card with an error and work in another card. After a request that fails or is cancelled, the card also stays folded.

If your own code calls `checkValidity()`, the browser reports a field the same way. So that call also opens a folded card with a field that fails its check.

A card does not fold when the server changes `collapsed` while it shows an error message or an open modal.

An accordion card is an Alpine component with its own `x-data`, so it rejects an `x-data` of yours. Put your Alpine state on an element around the card. An `x-ref` on the card or inside it belongs to the card, so code outside the card cannot reach it through `$refs`.

A card inside an accordion card stays a plain card unless it has its own `accordion`. Each accordion card folds only its own parts.

## Collapsed

`collapsed` folds an accordion card in the HTML from the server, so the card does not open and close while the page loads. For example, `:collapsed="$record->exists"` folds the sections of a record that the user already saved.

```blade
<x-card heading="Notes" accordion collapsed>
    <x-input id="note" label="Note" wire:model="form.note" />
</x-card>
```

The input has an id, so a link to the fragment `#note` opens the folded card that holds it.

When the server changes `collapsed`, the card folds or opens to match. Other Livewire updates keep the folds that the user made.

## Group

`<x-card.group>` joins cards into one block. The cards share their borders, and only the outer corners are round. Each accordion card in a group folds on its own, so the user can open several at once.

```blade
<x-card.group>
    <x-card heading="Contact" accordion body-class="grid gap-6 sm:grid-cols-2">
        <x-input label="Email" type="email" wire:model="form.email" />
        <x-input label="Phone" wire:model="form.phone" />
    </x-card>

    <x-card heading="Address" accordion collapsed>
        <x-input label="Street" wire:model="form.street" />
    </x-card>
</x-card.group>
```

Put each card directly in the group. A card inside another element does not join the others.

## Form

`form` renders the group as a `<form>`, so one submit sends the fields of all cards. Put the submit button in a card of its own, so that folding a card never hides it. This example submits to `$refresh`. Use your save method instead. If a card holds a password, a code, or a token, add `method="POST"` to the group.

```blade
<x-card.group form wire:submit="$refresh">
    <x-card heading="Company" accordion>
        <x-input label="Name" wire:model="form.company_name" required />
    </x-card>

    <x-card heading="Address" accordion>
        <x-input label="Street" wire:model="form.company_street" />
    </x-card>

    <x-card>
        <x-slot:footer>
            <flux:card.actions>
                <flux:button type="submit" variant="primary">Save</flux:button>
            </flux:card.actions>
        </x-slot:footer>
    </x-card>
</x-card.group>
```

## Flux Internals

The card builds on parts of Flux that the Flux docs do not cover: CSS variables, data attributes, and the way Flux draws a card. A Flux update can change them without notice. The kit uses them in `resources/css/app.css` and `resources/js/components/card.js`. After you upgrade Flux, search for each name in `vendor/livewire/flux/dist/flux.css` and `vendor/livewire/flux/stubs/resources/views/flux`, then check the examples on this page.

| Internal                                                                 | Where the kit uses it                                                              | What breaks when it changes                         |
|--------------------------------------------------------------------------|------------------------------------------------------------------------------------|-----------------------------------------------------|
| `--flux-card-part-py`                                                    | `app.css`: the padding under a folded header                                       | A folded card keeps a gap under its header.         |
| `--flux-card-band-radius`                                                | `app.css`: the bottom corners of a folded header band                              | A folded separated card gets square corners.        |
| `--flux-bleed-top-radius` and `--flux-bleed-bottom-radius`               | `app.css`: content that bleeds to the edge where cards in a group meet             | That content keeps round corners at the seam.       |
| `--flux-card-body-clip-top-radius` and `--flux-card-body-clip-bottom-radius` | `app.css`: the edge of a flush panel where cards in a group meet               | The edge of the panel is cut at the seam.           |
| `data-flux-card`, `data-flux-card-header`, `data-flux-card-body`, `data-flux-card-footer`, and `data-flux-card-actions` | `app.css` and `card.js`: find a card and its parts | Folding, the folded look, and the group stop working. |
| `data-flux-button` and `data-flux-button-square`                         | `app.css`: a button in the footer actions fills the width on a phone, and a square button in a group stays square | A button inside a wrapper stays narrow on a phone, or a square button stretches. |
| `data-flux-button-group`, `data-flux-input`, and `data-flux-input-group`  | `app.css`: buttons in a group or an input keep their width on a phone              | These buttons stretch on a phone.                   |
| `--flux-card-hang-y`                                                     | `app.css`: the gap between footer text and the footer actions on a phone            | The gap above the first button is not 8px.          |
| `data-flux-card-body-variant`                                            | `app.css`: inset panels in a group keep their corners                              | Inset panels in a group get square corners.         |
| `data-flux-error`                                                        | `card.js`: a folded card opens when an error message appears in it                 | Server errors stay hidden in folded cards.          |

The kit also relies on how Flux draws a card:

- A divided card draws its divider as the bottom border of the header. With `divider="inset"`, Flux draws it on the `::after` of the header instead. A folded header removes both.
- The faint highlight of a card is the `::after` of the card. A group hides it on every card after the first.
- Flux lays out a header and a footer as a grid of three columns, and puts the actions in the third column. On a phone, the kit spans the footer actions over all columns, in a row of their own.
- Flux gives the actions a start margin of 1rem, and an end margin that hangs into a band's corner. On a phone, the kit removes both margins from the footer actions. It also turns their flex row into a column.
- Flux gives the last header of a card less padding below its text. Folded parts stay in the DOM, so the kit copies that padding for a header with no part shown below it. The kit also rounds the bottom corners of that header, which Flux does not.

## Disabled

`disabled` on a card or a group disables every kit input inside it, so a form sets it once. An input reads it with `@aware`. An input that sets its own `disabled` keeps it, also `false`. Buttons do not follow it, so hide or disable the submit button yourself.

```blade
<x-card heading="Company" disabled>
    <div class="space-y-6">
        <x-input label="Name" wire:model="form.locked_company_name" />
        <x-select label="Country" wire:model="form.locked_company_country" :options="['MY' => 'Malaysia', 'SG' => 'Singapore']" />
        <x-input label="Reference" wire:model="form.locked_company_reference" :disabled="false" />
    </div>
</x-card>
```

In a Livewire component with `App\Livewire\Concerns\CanBeDisabled`, pass `$disabled` to the group: `<x-card.group form wire:submit="save" :$disabled>`. An input inside a nested Livewire component does not follow it reliably, because that component renders again on its own, without the card. Pass `disabled` to the nested component instead.

## Reference

### Props

| Prop              | Default | Description                                                                                 |
|-------------------|---------|---------------------------------------------------------------------------------------------|
| `heading`         |         | The heading in the header. It is also a slot.                                               |
| `subheading`      |         | Text under the heading. It is also a slot.                                                  |
| `accordion`       | `false` | Lets the user fold the body and the footer. Without a heading or a part to fold, the card stays plain. |
| `collapsed`       | `false` | Folds an accordion card in the HTML from the server. The card follows when the value changes. |
| `body`            | `divided` | The body style of the Flux card. `seamless` removes the lines. See [Body](#body).      |
| `body-class`      |         | Classes for the body.                                                                       |
| `disabled`        | `false` | Disables every kit input inside the card. See [Disabled](#disabled).                        |
| Flux card props   |         | `variant`, `divider`, `size`, and `highlight`. See the [Flux card](https://fluxui.dev/components/card). |

### Slots

| Slot         | Description                                                                                       |
|--------------|---------------------------------------------------------------------------------------------------|
| Default      | The body.                                                                                         |
| `heading`    | The heading. Its attributes go to `<flux:card.heading>`, such as `level`, `size`, and `accent`.   |
| `subheading` | Text under the heading. Its attributes go to `<flux:card.subheading>`.                            |
| `actions`    | Buttons at the right end of the header. Its attributes go to `<flux:card.actions>`.               |
| `footer`     | The footer below the body. Its attributes go to `<flux:card.footer>`.                             |

### Attributes

All other attributes go to the card, such as `class`, `id`, and `wire:key`. An accordion card rejects `x-data`.

### Group

| Prop   | Default | Description                    |
|--------|---------|--------------------------------|
| `form` | `false` | Renders the group as a `<form>`. |
| `disabled` | `false` | Disables every kit input in its cards. See [Disabled](#disabled). |

All other attributes go to the group, such as `class` and `wire:submit`.

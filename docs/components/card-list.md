# Card List

`<x-card-list>` shows a short list of records, with one `<x-card-list.item>` for each record. The user sees the list as a grid of cards or as rows. Use it on public pages that list few records. Staff pages keep the [DataTable](data-table.md).

```blade
<x-card-list label="Permits">
    <x-card-list.item>
        <x-slot:checkbox>
            <x-checkbox wire:model="form.permits.101" aria-label="Select Food stall permit" no-error-message />
        </x-slot:checkbox>
        <x-slot:title>Food stall permit</x-slot:title>
        <x-slot:badges><flux:badge size="sm" color="green">Approved</flux:badge></x-slot:badges>
        Lot 12, Jalan Pasar
        <x-slot:details>Expires 31 Dec 2027</x-slot:details>
        <x-slot:action><flux:button size="sm" variant="primary">Renew</flux:button></x-slot:action>
        <x-slot:menu>
            <flux:dropdown position="bottom" align="end">
                <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" aria-label="More actions" />
                <flux:menu>
                    <flux:menu.item icon="arrow-down-tray">Download</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-slot:menu>
    </x-card-list.item>

    <x-card-list.item>
        <x-slot:checkbox>
            <x-checkbox wire:model="form.permits.102" aria-label="Select Signboard permit" no-error-message />
        </x-slot:checkbox>
        <x-slot:title>Signboard permit for the shop at the corner of the morning market</x-slot:title>
        <x-slot:badges><flux:badge size="sm" color="amber">Pending</flux:badge></x-slot:badges>
        No. 3, Jalan Besar
        <x-slot:details>Sent 4 Nov 2026</x-slot:details>
        <x-slot:action><flux:button size="sm">View</flux:button></x-slot:action>
        <x-slot:menu></x-slot:menu>
    </x-card-list.item>
</x-card-list>
```

The default slot of an item is its body, below the title. All the other item slots are optional.

## Views

The list has two views. A switch above the list changes the view.

- The grid shows each item as a card. It has 1 column, 2 columns from the `sm` breakpoint, and 3 columns from `lg`. The main button stretches, and the menu is at its end.
- The rows show the items as one list with dividers. From `md`, the details and the actions have a fixed width.
- Below `md`, the rows are a compact list with dividers and no fixed widths.

Before the user picks a view, a screen below `md` shows the grid, and a wider screen shows the rows.

The list does not save the choice. The choice stays through load more and filter changes. A new page load starts with the default. The choice is also lost if the page removes the whole component, for example with an `@if` around it.

## Row Alignment

From `md`, the details and the actions of all rows line up. The main button starts at the start of the actions column, and the menu is at its end.

A slot that you pass keeps its column, also when the slot is empty. So pass the same slots to every item of a list. Put a checkbox on all items or on none.

`details-width` and `actions-width` set the two widths. The defaults are `16rem` and `10rem`.

```blade
<x-card-list label="Payments" details-width="10rem" actions-width="8rem">
    <x-card-list.item>
        <x-slot:title>Permit fee</x-slot:title>
        <x-slot:details>RM 120.00</x-slot:details>
        <x-slot:action><flux:button size="sm">Receipt</flux:button></x-slot:action>
    </x-card-list.item>
    <x-card-list.item>
        <x-slot:title>Signboard deposit</x-slot:title>
        <x-slot:details>RM 1,000.00</x-slot:details>
        <x-slot:action><flux:button size="sm">Receipt</flux:button></x-slot:action>
    </x-card-list.item>
</x-card-list>
```

## Filters

Put the filter controls of the page in the `filters` slot. They share one line with the switch. A control without a visible label needs an `aria-label`.

```blade
<x-card-list label="Permits">
    <x-slot:filters>
        <x-input wire:model="form.permit_search" class="max-w-xs" placeholder="Search permits" aria-label="Search permits" />
    </x-slot:filters>

    <x-card-list.item>
        <x-slot:title>Food stall permit</x-slot:title>
    </x-card-list.item>
</x-card-list>
```

The component only places the controls. The page owns the search, the filters, the summaries, and the actions.

## Checkbox

The component only places the content of the `checkbox` slot. The page binds the checkbox and gives it an `aria-label` that names the record. Use `<x-checkbox>` with `no-error-message`. To hold the selected records in one array, bind each checkbox to that array and give it a `value`, as in the example of [Load More](#load-more).

## Empty State

A list with no item shows `common/records.none`. Use the `empty` slot for another text. An empty list shows no switch and no footer. The filters stay, so the user can change them.

```blade
<x-card-list label="Permits">
    <x-slot:empty>You have no permits yet.</x-slot:empty>
</x-card-list>
```

## Load More

The trait `App\Livewire\Concerns\LoadsMore` gives a page the records in steps of 10. Give the records of the query to the list with `loaded()`. Give `has-more` the result of `hasMorePages()`. This needs no count query.

```php
use App\Domain\User\Models\User;
use App\Livewire\Component;
use App\Livewire\Concerns\LoadsMore;
use Illuminate\Contracts\Pagination\Paginator;
use Livewire\Attributes\Computed;

class Permits extends Component
{
    use LoadsMore;

    public string $search = '';

    /** @var list<string> */
    public array $selected = [];

    /**
     * @return Paginator<int, Permit>
     */
    #[Computed]
    public function permits(): Paginator
    {
        /** @var User $user */
        $user = auth()->user();

        return $this->loaded(
            Permit::query()
                ->whereBelongsTo($user)
                ->whereLike('title', "%{$this->search}%")
                ->latest()
                ->orderByDesc('id'),
        );
    }

    public function clearFilters(): void
    {
        $this->reset('search');
        $this->resetLoaded();
    }

    /**
     * @return list<string>
     */
    protected function filterProperties(): array
    {
        return ['search'];
    }
}
```

```html
<x-card-list :has-more="$this->permits->hasMorePages()" label="Permits">
    <x-slot:filters>
        <x-input wire:model.live.debounce="search" placeholder="Search" aria-label="Search" />
    </x-slot:filters>

    @foreach($this->permits->items() as $permit)
        <x-card-list.item wire:key="permit-{{ $permit->id }}">
            <x-slot:checkbox>
                <x-checkbox wire:model="selected" value="{{ $permit->id }}" aria-label="Select {{ $permit->title }}" no-error-message />
            </x-slot:checkbox>
            <x-slot:title>{{ $permit->title }}</x-slot:title>
        </x-card-list.item>
    @endforeach
</x-card-list>
```

- The trait does not order, scope, or authorize the records. The query of the page does that. Give the query a fixed order.
- `filterProperties()` names the properties whose change shows the first 10 records again. A method that changes a filter calls `resetLoaded()`.
- `loadLimit` holds the number of records to load. It is locked, so the browser cannot set it.
- Give each item a `wire:key`.

The "Load more" button shows while more records exist. After a click, the focus moves to the first new item. A screen reader hears the text of `common/lists.loaded`, and then that item.

If your method has another name than `loadMore()`, give the name to `load-more`, for example `load-more="showMore"`.

## Live Example

The example lists the countries in the local database.

```blade
<livewire:pages.local.examples.card-list />
```

## Reference

### Props

`<x-card-list>`:

| Prop            | Default      | Description                                                                |
|-----------------|--------------|----------------------------------------------------------------------------|
| `has-more`      | `false`      | Shows the "Load more" button when the list has items.                      |
| `load-more`     | `'loadMore'` | The Livewire method that the button calls.                                 |
| `label`         |              | The `aria-label` of the list.                                              |
| `details-width` | `16rem`      | The width of the details in the rows, from `md`.                           |
| `actions-width` | `10rem`      | The width of the actions in the rows, from `md`.                           |

`<x-card-list.item>` has no props.

### Slots

`<x-card-list>`:

| Slot      | Description                                                 |
|-----------|-------------------------------------------------------------|
| Default   | The items.                                                  |
| `filters` | The filter controls of the page, on the line of the switch. |
| `empty`   | The text of an empty list.                                  |

`<x-card-list.item>`:

| Slot       | Description                   |
|------------|-------------------------------|
| `checkbox` | A checkbox before the title.  |
| `title`    | The name of the record.       |
| `badges`   | Badges after the title.       |
| Default    | The body, below the title.    |
| `details`  | Facts in their own column.    |
| `action`   | The one main button.          |
| `menu`     | A menu with the other actions. |

### Attributes

Attributes of `<x-card-list>` go to its root element. The root has its own `x-data`, so put your Alpine state on an element around the list: an `x-data` on the list throws an `InvalidArgumentException`. Attributes of `<x-card-list.item>`, such as `wire:key`, go to the `<li>`. Attributes of the `filters` slot, such as `class`, go to the element around the controls.

### Trait

| Member               | Description                                                                              |
|----------------------|------------------------------------------------------------------------------------------|
| `loadLimit`          | The number of records to load. It starts at 10 and is locked.                            |
| `loadMore()`         | Adds 10 to the limit.                                                                    |
| `loaded()`           | Takes a query or a relation, and gives a simple paginator with the records to the limit. |
| `resetLoaded()`      | Sets the limit back to 10.                                                               |
| `filterProperties()` | The properties whose change sets the limit back to 10. It gives an empty list by default. |

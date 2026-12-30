# Tabs

A tab set shows a bar of tabs and the content of the current tab. A click on a tab swaps only the content. The page does not load again, and at first only the current tab mounts its content.

```blade
<livewire:pages.local.examples.tabs query-as="intro" />
```

A tab set lives in a Livewire component that uses the `InteractsWithTabs` trait. The component lists its tabs in `tabs()`, and its view puts a bar and `<x-tabs.content>` where they belong:

```php
use App\Livewire\Component;
use App\Livewire\Components\Tab;
use App\Livewire\Concerns\InteractsWithTabs;

class ProjectTabs extends Component
{
    use InteractsWithTabs;

    /**
     * @return list<Tab>
     */
    public function tabs(): array
    {
        return [
            Tab::make('overview')->label((string) __('projects.tabs.overview'))->content(Overview::class),
            Tab::make('members')->label((string) __('projects.tabs.members'))->content(Members::class)->keepAlive(),
        ];
    }
}
```

```html
<div>
    <x-tabs :$tabs :$currentTab :query-as="$queryTabAs" />

    <x-tabs.content :panels="$tabPanels" :$currentTab class="mt-4" />
</div>
```

The trait gives the view these variables:

- `$tabs`: the visible tabs, for the bar.
- `$currentTab`: the current tab.
- `$tabPanels`: the tabs whose content renders now, for `<x-tabs.content>`.
- `$queryTabAs`: the URL key of the tab set, for the bar.

## How a Switch Works

Each tab is a link. A plain click calls `InteractsWithTabs::switchTab()` on the component that owns the tab set, so only that component renders again. The bar marks the clicked tab at once. The current content stays until the server answers, and dims when the answer takes longer than 200 ms. A kept-alive tab that already rendered shows at once, without the dim. When the user clicks again before the server answers, the last click wins. When a request fails, the bar marks the current tab again. A middle click, a click with Ctrl or Cmd, and "open in new tab" follow the link.

`InteractsWithTabs::switchTab()` ignores a tab that is unknown, hidden, or disabled. A tab can also change in another way, for example with the Back button. The trait then checks the tab in the same way and keeps the tab it had.

## The URL

The tab set keeps its tab in the URL, under the key from `queryTabAs()`. The default is `tab`. A switch changes only this key and keeps all other query parameters, such as the search of a table. Each switch adds a step to the browser history, so Back opens the tab before.

The default tab is the tab that opens without a key in the URL. See [The Default Tab](#the-default-tab). Its key stays out of the URL, so the page keeps a clean URL. For the default tab, the `$tab` property holds an empty string. To read the current tab in code, use `$this->currentTab`. It gives the `Tab`, also for the default tab.

If the page has more than one set, or if `tab` already means something on the page, give the tab set another key:

```php
public function queryTabAs(): string
{
    return 'section';
}
```

When the URL holds a tab that is unknown, hidden, or disabled, the tab set opens the default tab. When no tab is available, the page answers 404.

A tab set can be only one part of a page, such as the tabs below the form of a record. Then it must not take the whole page down. Return `true` from `rendersWithoutTabs()`, and the set mounts without a tab instead: `$this->currentTab` is `null`, and `$tabPanels` is empty. Check `$tabs` in the view, so that the bar and its spacing stay out:

```php
protected function rendersWithoutTabs(): bool
{
    return true;
}
```

```html
<div>
    @if($tabs !== [])
        <x-tabs :$tabs :$currentTab :query-as="$queryTabAs" />

        <x-tabs.content :panels="$tabPanels" :$currentTab class="mt-4" />
    @endif
</div>
```

### The Default Tab

`defaultTab()` names the default tab by its slug. Without it, the default tab is the first tab that is visible and not disabled. The same applies when the named tab is hidden, disabled, or unknown.

For example, a workflow page opens the step that needs action:

```php
protected function defaultTab(): ?string
{
    return $this->project->hasPlan() ? 'members' : 'billing';
}
```

A tab in the URL wins over `defaultTab()`. A clean link opens the default tab of that moment.

The kit calls `defaultTab()` on each request, more than once. So keep it cheap.

The kit does not refresh the page by itself. The app does that, for example after a save. When the default changes, a user on the default tab moves to the new default, and the URL stays clean. A user on another tab stays there.

A user can have unsaved input when the default moves. A load-fresh tab then loses the input. A tab with `keepAlive()` keeps it, and the input is there when the user comes back. So give a step with a form `keepAlive()`. See [Load Fresh and Keep Alive](#load-fresh-and-keep-alive).

`keepAlive()` has two limits:

- A browser reload loses the input.
- A step that becomes hidden or disabled loses the input too. So leave a finished step available.

## Bars

`<x-tabs>` renders a [Flux tabs](https://fluxui.dev/components/tabs) bar. It keeps the Flux default look, the underline. `variant` goes to Flux, so `segmented` and `pills` work too.

```blade
<livewire:pages.local.examples.tabs query-as="segmented" variant="segmented" />
```

```blade
<livewire:pages.local.examples.tabs query-as="pills" variant="pills" />
```

`<x-tabs.navbar>` renders the tabs as a [Flux navbar](https://fluxui.dev/components/navbar).

```blade
<livewire:pages.local.examples.tabs query-as="navbar" bar="navbar" />
```

`<x-tabs.navlist>` renders the tabs as a vertical [Flux navlist](https://fluxui.dev/components/navlist). Put the bar and the content side by side, and give the content `orientation="vertical"`, so it slides in from the top:

```html
<div class="flex gap-6">
    <x-tabs.navlist :$tabs :$currentTab :query-as="$queryTabAs" class="w-40 shrink-0" />

    <x-tabs.content :panels="$tabPanels" :$currentTab orientation="vertical" class="min-w-0 flex-1" />
</div>
```

```blade
<livewire:pages.local.examples.tabs query-as="navlist" bar="navlist" />
```

All bars take the same props. `aria-label` gives the bar a name for screen readers. Use it when the page has more than one bar, so the user can tell them apart:

```blade
<livewire:pages.local.examples.tabs query-as="labelled" aria-label="Profile sections" />
```

Other attributes go to the Flux component, except `x-data`: the bar has its own Alpine behavior. For a bar in a card, see [Card Tabs](card.tabs.md).

### Narrow Screens

`<x-tabs>` and `<x-tabs.navbar>` scroll sideways when their tabs do not fit, so the page does not get wider than the screen. The edge of the `<x-tabs>` bar fades out. The bar scrolls the current tab into view, clear of the fade. It does this when the page opens, after a click, and when the tab changes in another way, such as with the Back button.

The bar also scrolls again when its size or the size of a tab changes. So a bar in a dialog, a folded card, or a hidden panel shows its current tab when it appears. A tab that gets keyboard focus scrolls into view too. A mouse press does not move the bar, and a bar that the user scrolled stays where it is until a size changes.

A `class` on `<x-tabs>` goes on the inner bar, inside the scroll area. So put a layout class, such as a margin or a width, on an element around the bar. In a flex or grid row, give that element `min-w-0`, or the row keeps the full width of the tabs and the page gets wider.

## Content

`<x-tabs.content>` renders the content of `$tabPanels`. The content of a tab is a Livewire component or a view:

```php
Tab::make('overview')->content(Overview::class),
Tab::make('help')->content(view('projects.help')),
Tab::make('owner')->content(fn (): string => $this->project->isCompany() ? CompanyOwner::class : PersonOwner::class),
```

A Closure runs only when the tab renders. A string that is not a Livewire component class throws a `LogicException`, and so does a tab without content when it renders.

`params()` gives the content its props: the mount parameters of a component, or the data of a view. `:params` on `<x-tabs.content>` gives props to every tab, and they win over the props of a tab.

```php
Tab::make('members')->content(Members::class)->params(['role' => 'editor']),
```

```html
<x-tabs.content :panels="$tabPanels" :$currentTab :params="['project' => $project]" />
```

New content fades in for 150 ms after a click. The content of the first page load shows without the fade. The fade stays off when the system asks for reduced motion.

## Load Fresh and Keep Alive

By default, a tab loads fresh. When the user leaves it, its content goes away. When the user comes back, the content mounts again from the start.

`keepAlive()` keeps the content of a tab. After the first visit, it stays mounted and hidden. When the user comes back, the tab shows at once, with its state and the input that the user did not save. Both kinds can be in one tab set.

In the example, Profile stays alive and Notes loads fresh. Type in both fields, open the other tab, and come back.

```blade
<livewire:pages.local.examples.tabs query-as="keep-alive" />
```

Only a Livewire component can stay alive. A view renders inside the component that owns the tab set. It has no state of its own, so `keepAlive()` on a view throws a `LogicException`. A kept-alive tab that becomes hidden or disabled leaves the page.

## Lazy

`lazy()` mounts the Livewire content with [Livewire lazy loading](https://livewire.laravel.com/docs/lazy). The tab shows the placeholder of the component at once, and the content loads in a second request. Use it for content that takes long to load. It has no effect on a view.

```php
Tab::make('reports')->content(Reports::class)->lazy(),
```

Do not use `lazy()` for content that only `mount()` protects. The browser gets a snapshot of the placeholder before `mount()` runs, and a request with that snapshot can render the content.

## Hidden and Disabled

`hidden()` takes a tab out of the bar. `visible()` does the same with the opposite value. They share one state, so the last call wins. `disabled()` keeps a tab in the bar, greyed out, without a link. A hidden or a disabled tab never opens. Each takes a bool or a Closure:

```php
Tab::make('audit')->content(Audit::class)->visible(fn (): bool => auth()->user()->can('audit.view')),
Tab::make('billing')->content(Billing::class)->disabled(! $this->project->hasPlan()),
```

The Closure runs on every request. So when the current tab becomes hidden or disabled, the tab set opens the default tab.

Without an argument, `hidden()`, `visible()`, and `disabled()` take `true`.

Hiding or disabling a tab only decides what the tab set shows. It does not protect the content. The content component must authorize the user in its own `mount()` and in its actions.

Content that must send the user away when it opens throws a redirect response in `mount()`, for example with `abort(to_route('password.confirm'))`. `ConfirmsIdentity::ensureIdentityConfirmed()` does this for the Security tab of the settings page. See [Identity Confirmation](../identity-confirmation.md). Do not use `$this->redirect()` there. After a tab click, the content mounts inside an update, and Livewire does not run the redirect of such a component. A thrown response works on the page load and after a tab click, and it also stops the render.

## Label, Icon, Badge, Dot, and Tooltip

`label()` is the text of a tab. Without it, the tab shows its slug. `icon()` takes the name of a [Flux icon](https://fluxui.dev/components/icon). `badge()` adds a small badge after the label, and `badgeColor()` takes a [Flux badge](https://fluxui.dev/components/badge) color.

`dot()` adds a small dot after the label, to mark a tab. It takes a label and a color:

```php
Tab::make('documents')->dot((string) __('projects.tabs.documents_missing'), 'red'),
```

The label is the text of the dot for screen readers. A blank label shows no dot. The label can be a Closure.

The color is `red`, `orange`, `amber`, `yellow`, `lime`, `green`, `emerald`, `teal`, `cyan`, `sky`, `blue`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`, or `rose`. Without a color, or with an unknown color, the dot is gray.

A tab can show a badge and a dot together. A dot has no tooltip of its own. In the underline, `segmented`, and `pills` bars, the dot of the open tab has a ring. So the dot stays visible on the accent color.

`tooltip()` shows a tooltip on the tab. `always` shows on every tab state. `disabled` shows only while the tab is disabled, so it can tell the user why. A disabled tab without `disabled` text shows the `always` text. The Billing tab in the examples is disabled and has a tooltip.

```php
Tab::make('tasks')
    ->label((string) __('projects.tabs.tasks'))
    ->icon('check-circle')
    ->badge(fn (): string => (string) $this->project->openTasks()->count())
    ->badgeColor('blue')
    ->tooltip(always: (string) __('projects.tabs.tasks_tooltip'), disabled: (string) __('projects.tabs.tasks_locked')),
```

`icon()`, `badge()`, and both tooltips take a Closure too.

## Title and Description

`title()` and `description()` hold text for the page, such as a heading above the content. No bar shows them. Put them where the page needs them:

```html
<flux:heading size="lg">{{ $currentTab->resolvedTitle() }}</flux:heading>
<flux:text>{{ $currentTab->resolvedDescription() }}</flux:text>
```

## Nested Tab Sets

A tab set inside the content of a tab is a Livewire component of its own. It uses the trait with its own key from `queryTabAs()`. It needs nothing else: a deep link such as `?tab=settings&tab-settings=notes` opens both levels. The inner set also reads its key when it mounts later, after a switch of the outer set. The outer tab does not collect the dots of the inner set.

When the user leaves the outer tab, the inner key stays in the URL. So when the user comes back, the inner set opens the tab that the user had.

A nested set with no available tab aborts with 404 when it mounts. This also applies when it mounts after a switch of the outer set. So give every nested set at least one tab that is always available, or let it render without tabs with `rendersWithoutTabs()`.

```blade
<livewire:pages.local.examples.tabs query-as="outer" nested />
```

## One Small Component per Tab Set

A switch renders the component that owns the tab set again. So put each tab set in its own small component, and let the page around it hold the rest. Then a switch sends and renders only the tab set, not the whole page. Pass the record of the page to the tab set as a prop, and to the tabs with `params()`.

One component holds one tab set. A second set on the same level needs its own component and its own key.

## Flux Internals

The bars build on parts of Flux that the Flux docs do not cover. A Flux update can change them without notice. The kit uses them in `resources/views/components/tabs.blade.php` and `resources/js/components/tabs.js`. After you upgrade Flux, search for each name in `vendor/livewire/flux-pro/stubs/resources/views/flux/tabs.blade.php`, `vendor/livewire/flux/stubs/resources/views/flux/navbar/index.blade.php`, and `vendor/livewire/flux-pro/dist/flux.js`. Then check the bars on a phone screen.

| Internal | Where the kit uses it | What breaks when it changes |
|----------|-----------------------|-----------------------------|
| `scrollable` and `scrollable:fade` on `flux:tabs`, and `scrollable` on `flux:navbar` | `tabs.blade.php` and `navbar.blade.php`: the bar scrolls sideways | The page gets wider than a phone screen. |
| The `ui-tabs-scroll-area` element around `ui-tabs` | `tabs.js`: the element that the bar scrolls | The current tab does not scroll into view. |
| The block `div` that Flux puts around the scroll area, with the grey background of `segmented` | `tabs.blade.php`: `flow-root` on it, and the `w-fit` wrapper of a segmented bar | A segmented bar fills the full width, or the underline moves down 4px. |
| The fade: a mask over the last 6rem of the scroll area | `tabs.js`: a tab in the last 6rem counts as hidden | The current tab stops under the fade. |
| `--flux-scroll-percentage`, an inline style on the scroll area, and its `updateScrollVariable()` method | `tabs.js`: sets the style again after a Livewire morph removes it | The fade comes back over the last tabs after each server update. |
| `data-flux-tab` and `data-selected` on a tab, `data-current` on a navbar item | `tabs.js`: marks the clicked tab | The mark does not move on a click. |
| `data-focus` on a tab that has keyboard focus | `tabs.js`: Flux moves the focus on arrow keys without `:focus-visible`, so the bar reads this attribute | Arrow keys leave the focused tab under the fade. |

## Reference

### Tab

`Tab::make()` takes the slug of the tab. The slug is the value in the URL. An empty slug throws an `InvalidArgumentException`. So does a slug that is a JSON value, such as `2`, `1e3`, `true`, or `null`, because Livewire decodes such values from the URL.

| Method          | Description                                                                                         |
|-----------------|-----------------------------------------------------------------------------------------------------|
| `label()`       | The text of the tab. The default is the slug.                                                       |
| `title()`       | Text for a heading on the page. The bars do not show it.                                            |
| `description()` | Text for the page under the title. The bars do not show it.                                         |
| `icon()`        | A Flux icon name, or a Closure.                                                                     |
| `badge()`       | A badge after the label: a string, an int, or a Closure.                                            |
| `badgeColor()`  | The color of the badge.                                                                             |
| `dot()`         | A dot after the label: a label for screen readers, and a color.                                     |
| `tooltip()`     | A tooltip: `always`, and `disabled` for a disabled tab. Each takes a Closure too.                   |
| `hidden()`      | Takes the tab out of the bar. A bool or a Closure. The default is `true`.                           |
| `visible()`     | The opposite of `hidden()`. The last call wins. The default is `true`.                              |
| `disabled()`    | Greys out the tab and stops it from opening. A bool or a Closure. The default is `true`.            |
| `content()`     | A Livewire component class, a view, or a Closure that returns one of them.                          |
| `params()`      | Props for the content. An array or a Closure.                                                       |
| `keepAlive()`   | Keeps a Livewire content mounted and hidden after the first visit.                                  |
| `lazy()`        | Mounts a Livewire content with Livewire lazy loading.                                               |

### Trait

| Member                 | Description                                                                                         |
|------------------------|-----------------------------------------------------------------------------------------------------|
| `tabs()`               | Required. Returns the tabs of the set.                                                              |
| `queryTabAs()`         | The URL key. The default is `tab`.                                                                  |
| `rendersWithoutTabs()` | `true` mounts the set without a tab when no tab is available, instead of answering 404. The default is `false`. |
| `defaultTab()`         | The slug of the default tab, or `null`. The default is `null`.                                      |
| `switchTab()`          | Opens a tab by its slug. It ignores a tab that cannot open.                                         |
| `$tab`                 | The slug of the current tab, or an empty string for the default tab.                                |
| `$this->currentTab`    | The current `Tab`.                                                                                  |

### Bar Props

`<x-tabs>`, `<x-tabs.navbar>`, and `<x-tabs.navlist>` take the same props.

| Prop          | Default | Description                                                     |
|---------------|---------|-----------------------------------------------------------------|
| `tabs`        |         | Required. The tabs, `$tabs` from the trait.                     |
| `current-tab` |         | The current tab, `$currentTab` from the trait.                  |
| `query-as`    | `tab`   | The URL key, `$queryTabAs` from the trait.                      |
| `aria-label`  |         | The name of the bar for screen readers.                         |

All other attributes go to the Flux component, such as `variant` and `class`. Do not set `x-data`. On `<x-tabs>`, a `class` goes on the inner bar. See [Narrow Screens](#narrow-screens).

### Content Props

| Prop          | Default      | Description                                                         |
|---------------|--------------|---------------------------------------------------------------------|
| `panels`      |              | Required. The tabs to render, `$tabPanels` from the trait.          |
| `current-tab` |              | The current tab, `$currentTab` from the trait.                      |
| `orientation` | `horizontal` | The direction of the slide: `horizontal` or `vertical`.             |
| `params`      | `[]`         | Props for the content of every tab. They win over the tab props.    |

All other attributes go to the element around the content, such as `class`.

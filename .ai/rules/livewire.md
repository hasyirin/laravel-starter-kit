---
paths:
  - 'app/Livewire/**'
---

# Livewire

## Use short translation keys
Translate UI text with short keys from PHP files under `lang/en/`, such as `__('user/settings.user_information.updated')`, never JSON sentence keys. Put shared labels in `lang/en/common/` (`buttons.php`, `inputs.php`).

## Keep components thin
A component authorizes the user and starts the work. Then it shows the result: a toast, a redirect, or state for the view. If the component has a form object, call the form's `save()`. If not, validate the input and call the Action class, for example `UpdateUserInformation::make()->execute($user, $this->name, $this->email)`. Do not write models or apply domain rules in a component. Reading data for the view is fine. If the component calls `save()` of more than one form, wrap the calls in `DB::transaction()`. Each form still runs its own `transaction()`, which nests in it. Put a new record on a property of the component or of a form only after `DB::transaction()` returns, because no snapshot puts back a property that was empty when the transaction started. If a component without a form object calls more than one Action class, wrap the calls in `DB::transaction()`. As the first step in the transaction, call `ModelSnapshot::restoreOnRollBack()` for each model that the component shows after a failure. Give each input property the name of the Action class key, so a `ValidationException` shows on the correct field.

Put the rules of a component in a `rules()` method or in the call of `validate()`, not in `#[Validate]`.

## Put render() last
Put the `render()` method at the end of the class, after all other methods. This includes private and protected helpers.

## Build forms with set() and save()
Extend `App\Livewire\Form`. Put a form in `app/Livewire/Forms/<Area>/<Model>Form.php`. Give it typed properties and a `rules()` method; do not use `#[Validate]`. Use one form for create and edit:
- `set(Model $model): static` fills the form from a record.
- A form for a child record takes the parent once, in `set()` or in `save()`. Pass it to `set()` when the parent exists before the form opens, as on an edit page: `set(Notebook $notebook, Note $note)`. Pass it to `save()` when the page creates the parent in the same request, as on a create page: `save(Organization $organization)`. A form can take the parent in either place, as `AddressForm` does. A page still passes it only once.
- Livewire rebuilds an unsaved model as a fully empty one on the next request. A new record then loses every value from the earlier request, such as its parent key. So the Action class sets the parent again on every save. It also sets every other value that the user does not enter, such as a certificate type.
- `save()` validates, then calls the Action class with `make()->execute()` inside `$this->transaction(fn () => ...)`, and returns the record. If the record is null, it creates one.
- A form never writes models itself. The Action classes do the writes. `transaction()` of `App\Livewire\Form` wraps them in `DB::transaction()`, so all writes commit or roll back together. An Action class that opens its own transaction nests in it. As its first step, `transaction()` calls `ModelSnapshot::restoreOnRollBack()` for each public or protected model property of the form, because a rollback does not reset models in memory. It does not see a private property of a subclass or trait, a typed property that is not set, or a model inside an array, a collection, or a nested form. If the form keeps another model after the save, such as a related model it shows, call `ModelSnapshot::restoreOnRollBack()` for it as the first step in the closure. Make a new record inside the closure, and return it from `save()`. The component puts it on a property, and a component that wraps the save in its own `DB::transaction()` does this only after that one returns.
- `transaction()` also puts the errors of a `ValidationException` from an Action class on the form's fields. It prefixes each key with the property name of the form, from `getPropertyName()`, also a key that already starts with it. Errors from `validate()`, `validateOnly()`, or the `save()` of a nested form keep their keys. If an Action class key differs from the form field, override `errorKey(string $key)`, as `LetterForm` does. Never catch a `ValidationException` in a form, and never write "form." as fixed text: a component can hold the form under another name, such as `public UserForm $userForm`, and the error then shows nowhere. Use `$this->mapErrors()` instead of `transaction()` only when the work must not run in a transaction, such as `ComposeLetterForm::print()`, which renders a PDF. See the Transactions section of `docs/livewire.md`.
- Mark each property that the user does not type with `#[Locked]`, such as the record and any flag that changes the rules. A browser can change any other public property.
- Do not put a `disabled` flag on a form. Disable the component with `CanBeDisabled`, and check a part that the user can or cannot change with the policy in `save()`.

## Disable a component with isDisabled(), and a field with editable()
Use `isDisabled()` for the whole component: the `disabled` prop and the update or create permission. Views get it as `$disabled`. Pass it once to the card. Call `ensureEnabled()` in `save()` and in every other action that changes data. Use `editable(string $part)` for one field that has its own rule, such as a value that is fixed after creation. The form defines `editable($part)`, and the component wraps it: `! $this->isDisabled() && $this->form->editable($part)`. In the view, write `:disabled="! $this->editable('department')"`. Do not add `$disabled ||`, because `editable()` already includes it. The form's `save()` must enforce the same rule, because a browser can send any value.

## Take route values as locked properties
Give a page component a typed public property for each route parameter, such as `#[Locked] public Role $role;`. Livewire fills it before `mount()`, so do not add the value as a `mount()` parameter or copy it in `mount()`. Use `mount()` only to authorize and to fill the form. Mark every route property with `#[Locked]`, because a browser can change any other public property. Pass a record to a child component as a locked model property, such as `:$role`, not as its id. Keep a record as a locked model property whenever possible, also when it comes later from an event: `show(int $id)` loads it into `#[Locked] public ?User $user`. Use a locked id with a `#[Computed]` record only when the record can be new, as in `RecordModal`. Livewire rebuilds an unsaved model as a fully empty one on the next request. A new record would lose its parent key and every other value.

## Run workflow steps with the component's transitionTo()
Run a state step with the component's `$this->transitionTo($model->state, Paid::class)` from `App\Livewire\Component`, not with `authorize()` and the state's `transitionTo()`. It checks the permission. The `exception()` hook of the base component turns any failed step into a Flux toast. This includes a step that an Action class runs, so do not catch step exceptions in a component. If a component defines its own `exception()`, call `parent::exception($e, $stopPropagation)` first.

## Never use em dashes
Never write an em dash (`—` or `&mdash;`) in the frontend. Rewrite the sentence, or use a comma, colon, period, or parentheses instead.

## Cut secondary text that adds no information
Add a description, hint, or secondary label only when it tells the user something the heading and controls do not. Examples are a reason, a consequence, a next step, or what a feature does. Cut text that only repeats the heading. If a screen looks bare without it, fix the layout. If you are not sure, ask the user.

## Type dates as Carbon in Livewire forms
Type date and date-time properties of Livewire forms and components as `?CarbonImmutable`, the date class of the app, not as `string`. Use `Flux\DateRange` and `Flux\DateTimeRange` for ranges. Keep a time of day as an `H:i` string, because Carbon always holds a date.

Keep the values in the app time zone, `app.timezone`. `<x-input.datetime>` shows and edits them in the time zone of the user, so do not convert them yourself.

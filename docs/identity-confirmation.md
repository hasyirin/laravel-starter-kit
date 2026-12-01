# Identity Confirmation

Identity confirmation is proof, shortly before a sensitive action, that the person at the browser is the user of the session. A confirmation method is a way to give it. The [glossary](../GLOSSARY.md#identity-confirmation) defines both terms. See [kit ADR-0029](adr/kit/0029-identity-confirmation-records-its-method.md).

## Where the Kit Asks for It

The kit asks in two ways: a dialog over the page, or the identity confirmation page.

### The Dialog

These actions open the dialog if the person has no fresh confirmation. The action then runs again after the confirmation. The dialog is `App\Livewire\Auth\IdentityConfirmationModal`. Each signed-in layout holds it.

- Enable, confirm, and disable two-factor authentication, in `App\Livewire\Settings\Security`.
- Regenerate the recovery codes, in `App\Livewire\Settings\TwoFactor\RecoveryCodes`.
- Open the passkey modal, in `App\Livewire\Settings\PasskeyModal`. Remove a passkey, in `App\Livewire\DataTables\Settings\PasskeyDataTable`.
- End a session, or end all other sessions, in `App\Livewire\DataTables\SessionDataTable`.
- Staff end a session, or all sessions, of another user in the Sessions tab of the user page. The table is `App\Livewire\DataTables\Internal\User\SessionDataTable`. It extends the table above.
- Deactivate or activate a user, in `App\Livewire\Pages\Internal\Controls\User\StatusModal`. It is on the user page.
- Start an impersonation, in `App\Livewire\Pages\Internal\Controls\User\ImpersonateModal`. It is on the users index and on the user page.
- Delete your own account, in `App\Livewire\Settings\DeleteUserForm`. It is in the Account tab of the settings page.

### The Identity Confirmation Page

The page stays for three cases:

- The Security tab of the settings page asks when it opens. `Security::mount()` calls `ensureIdentityConfirmed()`. A tab cannot show a dialog before it renders, so the person goes to the page. After the confirmation, the person returns to the Security tab of the same area. See [Routes and Access Areas](routing.md#how-a-tab-protects-its-content).
- A route with the `password.confirm` middleware of Fortify sends the person to the page. After the confirmation, the person returns to the route.
- A person can open the page directly. On the page, the form belongs to no component. So after the confirmation, it goes to url.intended, or to the home page of the highest area.

The page and the dialog use the same form, `App\Livewire\Auth\IdentityConfirmationForm`.

## Kit Methods

The kit has two confirmation methods, in the enum `App\Domain\User\Enums\ConfirmationMethod`:

| Method | Available when |
| --- | --- |
| Passkey | The passkeys feature is on, no impersonation is active, and the person at the browser has a passkey. |
| Password | The person at the browser has a password. |

The identity confirmation form shows only the methods that the person at the browser can use. If no method is available, the form says so.

During an impersonation, the impersonator gives the confirmation. The person at the browser is the impersonator, and the password method checks the password of the impersonator. A passkey belongs to one account, so it can only prove the impersonated user. So `App\Domain\User\Support\VerifyPasskey` answers 403 for a passkey confirmation during an impersonation. During an impersonation, an action that needs the passkey method cannot be confirmed. The form says that no method is available.

`StartImpersonation` and `StopImpersonation` call `IdentityConfirmation::forget()`. A confirmation never carries from one person to the other. `ImpersonateModal` checks the confirmation before `StartImpersonation` forgets it. `DeleteUserForm` answers 403 during an impersonation, so an impersonator cannot delete the account of the impersonated user.

## Use It in a Livewire Component

Use the trait `App\Livewire\Concerns\ConfirmsIdentity`. It gives these methods:

- `identityConfirmed(string $action, ?IsConfirmationMethod $by = null)` returns true if the user has a fresh confirmation. If not, it opens the dialog and returns false. Pass `__FUNCTION__` as the action name. In a Filament action closure, use `haltUnlessIdentityConfirmed()` (see [Filament Table Actions](#filament-table-actions)).
- `ensureIdentityConfirmed()` does the same check for a page. If the user has no confirmation, it throws a redirect to the identity confirmation page. Call it in `mount()`. Livewire does not run `$this->redirect()` for a component that mounts inside an update, such as a tab. A thrown response works there.

```php
public function regenerate(): void
{
    if (! $this->identityConfirmed(__FUNCTION__)) {
        return;
    }

    // The sensitive work.
}
```

### How the Dialog Works

1. The action calls `identityConfirmed(__FUNCTION__)`. The check fails, so the trait remembers the action name and opens `IdentityConfirmationModal`.
2. The person confirms in the dialog. The form tells the component, and the dialog closes.
3. The component calls the action again, from its first line. The check now passes, so the work runs.

The check inside the action is the protection. The dialog is not. A browser can call the action, or send the event of the form, without the dialog. So each sensitive action keeps its own check. See [kit ADR-0034](adr/kit/0034-identity-confirmation-for-an-action-happens-in-a-dialog-and-the-action-continues.md).

The action runs from its first line, so keep the check first. Make no change before it. An authorization check can come first.

Pass a case of a confirmation method as the second argument to ask for that method. The dialog then shows only that method:

```php
if (! $this->identityConfirmed(__FUNCTION__, SsoConfirmationMethod::Sso)) {
    return;
}
```

`ensureIdentityConfirmed()` takes the same optional method. Use it in `mount()`:

```php
public function mount(): void
{
    $this->ensureIdentityConfirmed();
}
```

The confirmation can time out while the page stays open, so the check in `mount()` is not enough. Check in each sensitive action too.

`ensureIdentityConfirmed()` sets the session value url.intended to the Security tab of the current area. Override `confirmationReturnUrl()` to return to another page. Only the tab gate uses it. An action never does, because an action returns to the page of its component.

### Filament Table Actions

A Filament table action runs in `callMountedAction`. Use the trait `App\Livewire\DataTables\Concerns\ConfirmsIdentityInActions`. It includes `ConfirmsIdentity`. Call `haltUnlessIdentityConfirmed()` in the closure of the action:

```php
->action(function (Passkey $passkey, Action $action): void {
    $this->haltUnlessIdentityConfirmed($action);

    resolve(DeletePasskey::class)($this->user(), $passkey);
})
```

If the user has no confirmation, the method opens the dialog and halts the action. The table action modal stays open. After the confirmation, the component calls `callMountedAction` again, and the action runs.

### The Password Limit

A person can give 5 wrong passwords in 1 minute. At the 6th try, the form says how many seconds to wait. The limit counts per person at the browser. During an impersonation, this is the impersonator. The dialog and the `password.confirm.store` route share the count. A right password clears it. `IdentityConfirmation::byPassword()` does the check.

## Session Data

`IdentityConfirmation` writes these session values:

| Key | Holds |
| --- | --- |
| auth.password_confirmed_at | The time of the last confirmation. This is the key of Fortify. It stays, so the `password.confirm` middleware of Fortify accepts each method. |
| auth.identity_confirmed_at.<value> | The time of the last confirmation by the method with that value. |

Call `IdentityConfirmation::record()` to write both times. Call `IdentityConfirmation::confirmed()` to read them:

- Without a method, `confirmed()` needs a fresh auth.password_confirmed_at.
- With a method, `confirmed()` needs both times to be fresh. A confirmation that Laravel or a package wrote without a method counts as a plain confirmation only. It does not pass a check for one method.
- All methods use the one timeout of Laravel, `auth.password_timeout`. It is `AUTH_PASSWORD_TIMEOUT`, and the default is 10,800 seconds.

`IdentityConfirmation::forget()` removes both keys.

## The Method Query on the Identity Confirmation Page

The identity confirmation page takes an optional `?method=` query with the value of a method. The query only filters what the form shows. If the value matches no listed method, the form shows every available method. The query grants nothing. The action checks the method again.

## Add a Confirmation Method

Do not edit `ConfirmationMethod`. It is a kit file, and each pull from the kit then conflicts. Write an enum in the app instead. See [kit ADR-0029](adr/kit/0029-identity-confirmation-records-its-method.md).

A good example is a new sign-in with an identity provider outside the app, through Laravel Socialite, such as MyDigital ID. The same provider can be a sign-in method. See [Add a Method or a Result](sign-in-log.md#add-a-method-or-a-result).

1. Write a string-backed enum that implements `App\Domain\User\Contracts\Enums\IsConfirmationMethod`.
    - `available()` takes the person at the browser. It returns true if the person can use the method.
    - `view()` returns the name of the Blade view of the method.
    - `redirectUrl()` returns the URL of the identity provider, or null. Null means the person confirms on the page, with no redirect.

    ```php
    enum SsoConfirmationMethod: string implements IsConfirmationMethod
    {
        case Sso = 'sso';

        public function available(User $person): bool
        {
            return filled($person->sso_subject);
        }

        public function view(): string
        {
            return 'sso.confirm-identity';
        }

        public function redirectUrl(): string
        {
            return route('sso.confirm');
        }
    }
    ```

2. Write the view of the method. The form includes it on the page and in the dialog, with the variable `$method`. One view serves both. For a redirect method, the view has a button that calls `confirmElsewhere(value)` on the form:

    ```blade
    <flux:button type="button" wire:click="confirmElsewhere(@js($method->value))">
        {{ __('sso/confirm-identity.button') }}
    </flux:button>
    ```

3. Check that the account from the identity provider belongs to the person at the browser, `Impersonation::personAtBrowser()`. If it does not, do not record a confirmation. If it does, call `IdentityConfirmation::record()`. For a Socialite flow, do this in the callback controller. Then send the person to url.intended:

    ```php
    $account = Socialite::driver('mydigitalid')->user();
    $person = Impersonation::personAtBrowser();

    abort_unless($person instanceof User && $person->sso_subject === (string) $account->getId(), 403);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    return redirect()->intended();
    ```

4. Add the class to `system.identity_confirmation.methods` in `config/system.php`:

    ```php
    use App\Domain\User\Enums\ConfirmationMethod;
    use App\Domain\User\Enums\SsoConfirmationMethod;

    'identity_confirmation' => [
        'methods' => [ConfirmationMethod::class, SsoConfirmationMethod::class],
    ],
    ```

5. Keep the labels in a lang file of the app, in both `lang/en` and `lang/ms`. Do not put them in the kit lang files.

Follow these rules:

- Keep the kit enum `ConfirmationMethod::class` in the list. If you remove it, the passkey and the password stop working.
- The order of the list sets the primary method and the fallbacks. The form shows the methods in this order.
- A value must be unique across the listed enums. A clash throws an exception.
- A value must not hold a dot, because the value is part of a session key.
- An enum that is not in the list fails when it records a confirmation.

An action that needs this method passes it to the trait, as shown above.

### The Redirect Flow

A redirect method sends the person away, so the dialog and the page state are gone when the person returns. The trait keeps a slot in the session, so the action can still run.

1. The person clicks the button. `confirmElsewhere(value)` finds the method and its `redirectUrl()`. If the method has no URL, nothing happens.
2. The trait stores the slot. It holds the component class, the page path, the action name, the state, the needed method, and the time. It also sets url.intended to the return URL: the page path, with the query string of the Referer.
3. The browser goes to the identity provider. The callback records the confirmation and redirects to url.intended.
4. The page loads and the component mounts. If the slot is valid, the component runs the action in a follow-up Livewire request, not in the GET request of the return.

On the identity confirmation page, the form belongs to no component. So `confirmElsewhere(value)` redirects to the URL of the method at once, and it writes no slot. url.intended keeps its earlier value: from the tab gate, the `password.confirm` middleware, or the dialog that sent the person away. If it has none, the callback goes to its default.

If the identity provider refuses, the person can open the identity confirmation page. url.intended still holds the page of the action, and the slot stays in the session. A confirmation there by any method that the action accepts sends the person back to that page. If the slot is still valid (see below), the waiting action continues.

The slot is valid only if all of these are true:

- It is less than 10 minutes old.
- Nobody used it yet. It is used once.
- The page path of the return equals the page path of the slot.
- The component class is the same.
- The confirmation is newer than the slot, and it is by the needed method, if there is one.

The trait forgets the slot in these cases: on any call of `identityConfirmed()`, when `ensureIdentityConfirmed()` redirects, and when a component of the class mounts.

Two hooks set what the slot keeps:

- `confirmationState(string $action)` returns an array to keep, or null. The default is an empty array. Null means the action does not continue after a redirect. `Security` returns null for `confirmTwoFactor`, because that action needs a code that the person typed.
- `restoreConfirmationState(string $action, array $state)` puts the state back before the action runs. `ImpersonateModal` keeps the id of the user and opens its dialog for that user again. `StatusModal` keeps the typed reason and opens its dialog again for the user of the page.

`ConfirmsIdentityInActions` keeps the name, arguments, and context of each mounted table action, and mounts them again. It does not keep the data of a Filament form. If an action cannot mount again, no action runs.

## Pull This Change Into an App

1. Add the key `identity_confirmation` to `config/system.php`. It must list the kit enum:

    ```php
    'identity_confirmation' => [
        'methods' => [ConfirmationMethod::class],
    ],
    ```

    If an app keeps an older `config/system.php` without it, the identity confirmation page and each confirmation throw an exception.

2. Rename the uses of the old trait ConfirmsPassword to `ConfirmsIdentity`. Rename the methods: passwordConfirmed becomes `identityConfirmed()`, and ensurePasswordConfirmed becomes `ensureIdentityConfirmed()`. The method passwordReturnUrl becomes `confirmationReturnUrl()`. An app override of the old name gives no PHP error, and then the user returns to the Security tab. So rename every override.
3. The view and the lang file moved from confirm-password to `confirm-identity`. Move your changes to the new files, `resources/views/livewire/auth/confirm-identity.blade.php` and `lang/en/auth/confirm-identity.php`. Do the same for `lang/ms`.
4. The lang key user/passkeys.confirm.separator is gone. The identity confirmation page uses `auth/confirm-identity.separator`.
5. The three dialogs lost their password field, and the three components lost the password property. If an app changed these views or the four lang texts, remove the password field and the password wording from them.
    - The views are `resources/views/livewire/pages/internal/controls/user/status-modal.blade.php`, `resources/views/livewire/pages/internal/controls/user/impersonate-modal.blade.php`, and `resources/views/livewire/settings/delete-user-form.blade.php`.
    - The texts are `user/users.impersonation.description`, `user/users.deactivation.description`, `user/users.activation.description`, and `user/settings.delete_account.confirm.description`.

## Upgrade an App to the Dialog

The identity confirmation of an action now happens in a dialog. See [kit ADR-0034](adr/kit/0034-identity-confirmation-for-an-action-happens-in-a-dialog-and-the-action-continues.md). An app must do these steps:

1. Pass the action name to `identityConfirmed()`. The call `identityConfirmed()` and the call `identityConfirmed($method)` now fail: the first argument is the action name. The first call throws `ArgumentCountError`, and the second throws `TypeError`. Write `identityConfirmed(__FUNCTION__)` or `identityConfirmed(__FUNCTION__, $method)`.
2. If an app checks identity confirmation inside a Filament table action closure, change it. The old kit pattern was `if (! $this->identityConfirmed()) return;` in `->action(function () {...})`. Use `App\Livewire\DataTables\Concerns\ConfirmsIdentityInActions` in place of `ConfirmsIdentity`. Add `Action $action` to the closure, and replace the check with `$this->haltUnlessIdentityConfirmed($action)`. In a closure, `__FUNCTION__` is `{closure}`, not a method name, and nothing would keep the table action modal open.
3. Remove an app override of `confirmationReturnUrl()` that you wrote for an action. It no longer affects actions. Only `ensureIdentityConfirmed()`, the tab gate, uses it.
4. Add `redirectUrl()` to each app enum that implements `IsConfirmationMethod`. Return null if the person confirms on the page. Return the URL of the identity provider for a redirect method, and add the button that calls `confirmElsewhere(value)` to its view.
5. If the app replaced the password partial `resources/views/livewire/auth/partials/confirm-identity/password.blade.php`, update it. It is now a form with `wire:submit="confirmPassword"` and a `wire:model` on `password`. The passkey partial now sets `event` on `<x-passkey-verify>`.
6. Put `<livewire:auth.identity-confirmation-modal />` in each signed-in layout that the app changed. The kit layouts `app`, `internal`, `local`, and `system` have it.
7. The identity confirmation page now renders `<livewire:auth.identity-confirmation-form>`. If the app changed `resources/views/livewire/auth/confirm-identity.blade.php`, move the changes to the form view `resources/views/livewire/auth/identity-confirmation-form.blade.php`.
8. The passkey JSON response of `App\Http\Responses\PasskeyConfirmationResponse` no longer removes url.intended from the session. It reads the value and leaves it. An app page that uses `<x-passkey-verify submit-route="passkey.confirm">` without the form must handle url.intended itself. See [Passkey Verify](components/passkey-verify.md).

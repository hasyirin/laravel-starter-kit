# Identity Confirmation

Identity confirmation is proof, shortly before a sensitive action, that the person at the browser is the user of the session. A confirmation method is a way to give it. The [glossary](../GLOSSARY.md) defines both terms. See [kit ADR-0029](adr/kit/0029-identity-confirmation-records-its-method.md) and [kit ADR-0035](adr/kit/0035-a-two-factor-code-confirms-identity-and-an-app-can-hide-the-password.md).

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
- Staff reset the two-factor authentication of another user, in `App\Livewire\Pages\Internal\Controls\User\Show`. It is on the user page. See [Staff Reset Two-Factor Authentication](#staff-reset-two-factor-authentication).
- Start an impersonation, in `App\Livewire\Pages\Internal\Controls\User\ImpersonateModal`. It is on the users index and on the user page.
- Delete your own account, in `App\Livewire\Settings\DeleteUserForm`. It is in the Account tab of the settings page.

The passkey modal sends the new passkey to routes of Fortify with the `password.confirm` middleware. If the confirmation expires while the modal is open, these routes answer 423. The modal then calls `PasskeyModal::show()` again, and that opens the dialog. The modal stays open. After a confirmation in the dialog, the modal keeps the typed name, and the person clicks the button again. After a redirect method, the page loads again, so the modal opens with the default name.

### The Identity Confirmation Page

The page stays for three cases:

- The Security tab of the settings page asks when it opens. `Security::mount()` calls `ensureIdentityConfirmed()`. A tab cannot show a dialog before it renders, so the person goes to the page. After the confirmation, the person returns to the Security tab of the same area. See [Routes and Access Areas](routing.md#how-a-tab-protects-its-content).
- A route with the `password.confirm` middleware of Fortify sends the person to the page. After the confirmation, the person returns to the route.
- A person can open the page directly. On the page, the form belongs to no component. So after the confirmation, it goes to url.intended, or to the home page of the highest area.

The page and the dialog use the same form, `App\Livewire\Auth\IdentityConfirmationForm`.

## Kit Methods

The kit has three confirmation methods, in the enum `App\Domain\User\Enums\ConfirmationMethod`:

| Method | Available when |
| --- | --- |
| Password | The person at the browser has a password, and the app does not hide it (see [Hide the Password](#hide-the-password)). |
| Two-factor code | The two-factor feature is on, and the person at the browser has confirmed two-factor authentication. |
| Passkey | The passkeys feature is on, no impersonation is active, and the person at the browser has a passkey. |

The identity confirmation form shows only the methods that the person at the browser can use. If no method is available, the form says so.

The form shows the password first, when it shows it. The two-factor code comes next, then the passkey, then the methods of the app in the order of `system.identity_confirmation.methods`.

The form shows one typed method at a time. If the person can use the password and the two-factor code, the form shows the password. An icon beside the label switches between the password and the two-factor code. After a wrong code, the form keeps the code field.

A recovery code does not confirm identity. A person who lost their authenticator and has no other method needs help from staff. See [Staff Reset Two-Factor Authentication](#staff-reset-two-factor-authentication).

During an impersonation, the impersonator gives the confirmation. The person at the browser is the impersonator, and the password method checks the password of the impersonator. A passkey belongs to one account, so it can only prove the impersonated user. So `App\Domain\User\Support\VerifyPasskey` answers 403 for a passkey confirmation during an impersonation. During an impersonation, an action that needs the passkey method cannot be confirmed. The form says that no method is available.

`StartImpersonation` and `StopImpersonation` call `IdentityConfirmation::forget()`. A confirmation never carries from one person to the other. `ImpersonateModal` checks the confirmation before `StartImpersonation` forgets it. `DeleteUserForm` answers 403 during an impersonation, so an impersonator cannot delete the account of the impersonated user.

### The Two-Factor Code

The person types the code from their authenticator app. `IdentityConfirmation::byTwoFactorCode()` checks it with the two-factor provider of Fortify, which refuses a code that was already used. A confirmation by a two-factor code also sets auth.password_confirmed_at, so the `password.confirm` middleware of Fortify accepts it.

During an impersonation, the impersonator types their own code. The person at the browser is the impersonator.

### Hide the Password

An app can hide the password from people who have a stronger method. List the methods in `system.identity_confirmation.password_unless` in `config/system.php`:

```php
'identity_confirmation' => [
    'methods' => [ConfirmationMethod::class],
    'password_unless' => [ConfirmationMethod::TwoFactor],
],
```

- If the person at the browser can use any listed method, the form does not show the password. The password does not confirm, also through the `password.confirm.store` route.
- If the person can use none of them, the password stays, so nobody loses their only method.
- The default is an empty list, so the password stays for everyone.
- The list can hold methods of the app, such as a new sign-in with MyDigital ID.
- An entry that is the password, or that is not a case of an enum in `system.identity_confirmation.methods`, throws an exception when the kit checks the password.

A person whose password is hidden, who has no passkey, and who lost their authenticator cannot confirm. They cannot open the Security tab either. Staff then reset the two-factor authentication of that person. See [Staff Reset Two-Factor Authentication](#staff-reset-two-factor-authentication).

### Staff Reset Two-Factor Authentication

Staff with `internal.controls.users.update-two-factor` reset the two-factor authentication of another user on the user page ([issue 106](https://github.com/hasyirin/laravel-starter-kit/issues/106)). The flow is:

1. The staff member clicks Reset in the two-factor authentication entry of the user details. Then they click Reset in the dialog.
2. The staff member confirms their own identity. `Show::resetTwoFactor()` checks `Show::twoFactorResettable()` first, and it changes nothing before the confirmation. The link and the dialog use the same check.
3. `App\Domain\User\Actions\Management\ResetUserTwoFactor` clears the two-factor secret, the recovery codes, and the confirmation time. It calls `Laravel\Fortify\Actions\DisableTwoFactorAuthentication`.
4. The user gets an email, `App\Domain\User\Notifications\TwoFactorWasReset`. It goes out on the queue, after the commit.
5. The user signs in with the password only, and confirms their identity with the password or a passkey. Then the user sets up two-factor authentication again on the Security tab.

Follow these rules:

- The reset ends no session, because the password does not change.
- If the two-factor feature needs a confirmation of the setup, a setup that the user never confirmed does not count. The entry shows that two-factor authentication is not enabled, and the reset changes nothing.
- Staff cannot reset their own two-factor authentication on the user page, also with `bypass-authorization`. During an impersonation, the impersonator cannot reset their own either, and the impersonated user cannot reset their own. So a reset always needs a second person. Staff use their own Security tab.
- Only a holder of `bypass-authorization` can reset another holder.
- A deleted user cannot be reset. A deactivated user can, because staff can activate the user again.
- A page with the disabled prop shows no reset and refuses it.
- The audit log records the reset as a change of `users.two_factor_confirmed_at`, with the staff member as the causer. The entry holds no secret and no recovery code, because the model hides them. See [kit ADR-0006](adr/kit/0006-log-every-column-except-hidden-ones.md).
- A user who set up two-factor authentication while the confirm option of the two-factor feature was off has no confirmation time. A reset of that user changes only hidden columns, so it writes no audit entry.

## Use It in a Livewire Component

Use the trait `App\Livewire\Concerns\ConfirmsIdentity`. It gives these methods:

- `identityConfirmed(string $action, IsConfirmationMethod|array|null $by = null)` returns true if the user has a fresh confirmation. If not, it opens the dialog and returns false. Pass `__FUNCTION__` as the action name. In a Filament action closure, use `haltUnlessIdentityConfirmed()` (see [Filament Table Actions](#filament-table-actions)).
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

Pass a method, or a list of methods, as the second argument. The dialog then shows only the listed methods that the person can use:

```php
if (! $this->identityConfirmed(__FUNCTION__, [ConfirmationMethod::TwoFactor, ConfirmationMethod::Passkey])) {
    return;
}
```

- A fresh confirmation by any listed method passes.
- A plain confirmation, with no method, does not pass.
- A list without the password never accepts the password, also when the person can use the password.
- An empty list throws an exception.
- One method is a list with one entry.
- The form can also tell the person to turn on two-factor authentication. It does this if the list holds the two-factor code, the two-factor feature is on, and the person can use no listed method. The hint links to the Security tab of the current area.
- During an impersonation, the form does not show this hint. The Security tab belongs to the impersonated user.

`ensureIdentityConfirmed()` and `haltUnlessIdentityConfirmed()` take the same optional method or list. Use `ensureIdentityConfirmed()` in `mount()`:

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

Wrong two-factor codes have their own limit of 5 a minute. It works the same way, and it does not share the count with the password. `IdentityConfirmation::byTwoFactorCode()` does the check.

## Session Data

`IdentityConfirmation` writes these session values:

| Key | Holds |
| --- | --- |
| auth.password_confirmed_at | The time of the last confirmation. This is the key of Fortify. It stays, so the `password.confirm` middleware of Fortify accepts each method. |
| auth.identity_confirmed_at.<value> | The time of the last confirmation by the method with that value. |

Call `IdentityConfirmation::record()` to write both times. Call `IdentityConfirmation::confirmed()` to read them:

- Without a method, `confirmed()` needs a fresh auth.password_confirmed_at.
- With a method or a list of methods, `confirmed()` needs auth.password_confirmed_at and the time of at least one listed method to be fresh. A confirmation that Laravel or a package wrote without a method counts as a plain confirmation only. It does not pass a check for a method.
- All methods use the one timeout of Laravel, `auth.password_timeout`. It is `AUTH_PASSWORD_TIMEOUT`, and the default is 600 seconds (10 minutes).

`IdentityConfirmation::forget()` removes both keys.

## The Method Query on the Identity Confirmation Page

The identity confirmation page takes an optional `?method=` query. It can hold several values, split by commas, such as `?method=two_factor,passkey`. The query only filters what the form shows. If no value matches a listed method, the form shows every available method. The query grants nothing. The action checks the methods again. A method value cannot hold a dot or a comma.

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

2. Write the view of the method. The form includes it on the page and in the dialog, with the variable `$method` (one case). One view serves both. For a redirect method, the view has a button that calls `confirmElsewhere(value)` on the form:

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

- Keep the kit enum `ConfirmationMethod::class` in the list. If you remove it, the password, the two-factor code, and the passkey stop working.
- The form shows the methods of the app after the kit methods, in the order of the list.
- A value must be unique across the listed enums. A clash throws an exception.
- A value must not hold a dot, because the value is part of a session key. It must not hold a comma, because the method query splits its values at commas.
- `available()` must not ask about other methods. Do not call `ConfirmationMethods::available()` or `ConfirmationMethod::Password->available()` in it. The password check reads `password_unless`, which calls `available()` of the listed methods, so the call loops.
- An enum that is not in the list fails when it records a confirmation.

An action that needs this method passes it to the trait, as shown above.

### The Redirect Flow

A redirect method sends the person away, so the dialog and the page state are gone when the person returns. The trait keeps a slot in the session, so the action can still run.

1. The person clicks the button. `confirmElsewhere(value)` finds the method and its `redirectUrl()`. If the method has no URL, nothing happens.
2. The trait stores the slot. It holds the signed-in user, the component class, the page path, the action name, the state, the needed methods (a list), and the time. During an impersonation, the signed-in user is the impersonated user. It also sets url.intended to the return URL: the page path, with the query string of the Referer.
3. The browser goes to the identity provider. The callback records the confirmation and redirects to url.intended.
4. The page loads and the component mounts. If the slot is valid, the component runs the action in a follow-up Livewire request, not in the GET request of the return.

On the identity confirmation page, the form belongs to no component. So `confirmElsewhere(value)` redirects to the URL of the method at once, and it writes no slot. url.intended keeps its earlier value: from the tab gate, the `password.confirm` middleware, or the dialog that sent the person away. If it has none, the callback goes to its default.

If the identity provider refuses, the person can open the identity confirmation page. url.intended still holds the page of the action, and the slot stays in the session. A confirmation there by any method that the action accepts sends the person back to that page. If the slot is still valid (see below), the waiting action continues.

The slot is valid only if all of these are true:

- It is less than 10 minutes old.
- The signed-in user is the user of the slot. A slot without a user, such as a slot from before the deploy of this check, is not valid.
- Nobody used it yet. It is used once.
- The page path of the return equals the page path of the slot.
- The component class is the same.
- A confirmation is newer than the slot, and it is by any needed method, if the slot lists any.

The trait forgets the slot in these cases: on any call of `identityConfirmed()`, when `ensureIdentityConfirmed()` redirects, and when a component of the class mounts.

Two hooks set what the slot keeps:

- `confirmationState(string $action)` returns an array to keep, or null. The default is an empty array. Null means the action does not continue after a redirect.
- `restoreConfirmationState(string $action, array $state)` puts the state back before the action runs. `ImpersonateModal` keeps the id of the user and opens its dialog for that user again. `StatusModal` keeps the typed reason and opens its dialog again for the user of the page.

`actionAwaitingRedirect()` returns the action, the methods, and the state of the slot, if the slot is valid for the component. Otherwise it returns null. It does not use the slot, so `mount()` of the component can call it. The trait mounts after `mount()`, and only then uses the slot.

### Confirm Two-Factor Authentication After a Redirect

`Security::confirmTwoFactor()` needs a code that the person typed. The slot keeps no code and no secret. The secret stays in the database, as before the redirect.

1. `Security::mount()` disables a setup that the person did not confirm. It keeps the setup only if `actionAwaitingRedirect()` returns a valid slot for `confirmTwoFactor`.
2. The action continues. `Security::restoreConfirmationState()` only marks that the code step comes back. It shows no secret.
3. `confirmTwoFactor()` checks the identity confirmation first. If the confirmation is not fresh, the dialog opens, and no secret shows.
4. After the check, `confirmTwoFactor()` opens the setup dialog again at the code step and stops. The dialog shows the same secret, and the code field is empty. If two-factor authentication is already on, or the secret is gone, no dialog opens.
5. The person types a new code, and `confirmTwoFactor()` runs again with it.

The return uses the slot. So a reload of the page after the return disables the unfinished setup. An expired slot, or a slot for another action or page, also disables it. If the person returns with no new confirmation, `ensureIdentityConfirmed()` forgets the slot. After the next confirmation, the Security tab disables the setup.

`ConfirmsIdentityInActions` keeps the name, arguments, and context of each mounted table action, and mounts them again. It does not keep the data of a Filament form. If an action cannot mount again, no action runs.

## Pull This Change Into an App

1. Add the key `identity_confirmation` to `config/system.php`. It must list the kit enum:

    ```php
    'identity_confirmation' => [
        'methods' => [ConfirmationMethod::class],
        'password_unless' => [],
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

## Upgrade an App to the Two-Factor Code

The two-factor code is now a confirmation method, and an action can accept a list of methods. See [kit ADR-0035](adr/kit/0035-a-two-factor-code-confirms-identity-and-an-app-can-hide-the-password.md). An app must do these steps:

1. Add `'password_unless' => []` to `system.identity_confirmation` in `config/system.php`. See [Hide the Password](#hide-the-password).
2. Rename the property `methodAwaitingConfirmation` to `methodsAwaitingConfirmation`. It is now a list of values, or null.
3. In the dialog and the form, the property `method` is now `methods`, a list of values. The `show` event of `IdentityConfirmationModal` takes `methods:` in place of `method:`. If an app view renders `<livewire:auth.identity-confirmation-form>` in a dialog, pass `:$methods`. The identity confirmation page still passes `:$method`, the query string.
4. In the form view `resources/views/livewire/auth/identity-confirmation-form.blade.php`, the variable for the methods that the person can use is now `$available`. The name `$methods` now means the public property, a list of strings. An old view that loops over `$methods` fails when it calls `view()` on a string. A replaced view also needs the new variable `$showingTwoFactorHint` to show the hint.
5. A method value cannot hold a comma. If an app enum has one, `ConfirmationMethods::all()` throws.
6. A waiting action that the old code stored in the session has the key `method`, and the new code reads `methods`. The new code finds no needed methods in it. After the deploy, the slot continues the action if any confirmation is newer than the slot. The action then checks its own method again. If that check fails, the dialog opens again. A slot lives 10 minutes, so this affects only a person who left for an identity provider during the deploy.
7. If the app changed `lang/en/auth/confirm-identity.php` or `lang/ms/auth/confirm-identity.php`, add the new keys `auth/confirm-identity.two_factor.label`, `auth/confirm-identity.two_factor.wrong`, `auth/confirm-identity.two_factor.throttled`, and `auth/confirm-identity.two_factor.hint`.
8. If the app replaced the kit partials of the form, add the partial for the two-factor code, `resources/views/livewire/auth/partials/confirm-identity/two-factor.blade.php`.

## Pull the Two-Factor Reset Into an App

Staff can now reset the two-factor authentication of another user. See [Staff Reset Two-Factor Authentication](#staff-reset-two-factor-authentication). An app must do these steps:

1. Add `'update-two-factor' => 'internal.controls.users.update-two-factor'` to `system.permissions.internal.controls.users` in `config/system.php`. Without the key, `config()->string()` throws. Then the page of a user with two-factor authentication fails for staff with `internal.controls.users.update` and without `bypass-authorization`.
2. Run the update seeders, so the permission exists. `UpdateSeeder` runs `PermissionSeeder`. Until the seeders run, Spatie throws `Spatie\Permission\Exceptions\PermissionDoesNotExist` for the same staff, and the same user pages fail.
3. Give the permission to the roles that do this work. A role with `bypass-authorization` has it already. `RoleSeeder` adds nothing by itself.
4. If the app replaced `resources/views/livewire/pages/internal/controls/user/show.blade.php` or `resources/views/livewire/pages/internal/controls/user/partials/details.blade.php`, add the entry and the dialog. Show the link and the dialog only when `Show::twoFactorResettable()` is true. If the app changed `lang/en/user/users.php` or `lang/en/user/permissions.php`, add the new keys. Do the same for `lang/ms`.
5. Keep a queue worker running. With `QUEUE_CONNECTION=sync`, a failed email breaks the request after the reset is saved.
6. An app listener for `Laravel\Fortify\Events\TwoFactorAuthenticationDisabled` now also runs on a staff reset.

## Upgrade an App to the 10-Minute Confirmation

An identity confirmation now lasts 600 seconds (10 minutes) by default, not 3 hours. An app must do these steps:

1. To keep another time, set `AUTH_PASSWORD_TIMEOUT` in `.env`, in seconds. An app that already sets it keeps its own time.
2. If the app changed `App\Livewire\Settings\Security`, compare `mount()`, `confirmTwoFactor()`, and `restoreConfirmationState()` with the kit. The code step of the two-factor setup now continues after a redirect method. An app override of `confirmationState()` that returns null for `confirmTwoFactor` stops this, and the setup starts again.
3. If the app changed `resources/js/components/passkey-modal.js`, add the part that handles the status 423. Without it, a person whose confirmation expires while they type the passkey name sees a raw error.

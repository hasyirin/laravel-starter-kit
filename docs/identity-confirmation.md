# Identity Confirmation

Identity confirmation is proof, shortly before a sensitive action, that the person at the browser is the user of the session. A confirmation method is a way to give it. The [glossary](../GLOSSARY.md#identity-confirmation) defines both terms. See [kit ADR-0029](adr/kit/0029-identity-confirmation-records-its-method.md).

## Where the Kit Asks for It

The Security tab of the settings page asks for identity confirmation when it opens. These actions check it again, each time they run:

- Enable, confirm, and disable two-factor authentication.
- Regenerate the recovery codes.
- Open the passkey modal, and remove a passkey.
- End a session, or end all other sessions.

Three dialogs ask for identity confirmation when they open, and again when the action runs:

- Deactivate or activate a user, in `App\Livewire\Pages\Internal\Controls\User\StatusModal`. It is on the user page.
- Start an impersonation, in `App\Livewire\Pages\Internal\Controls\User\ImpersonateModal`. It is on the users index and on the user page.
- Delete your own account, in `App\Livewire\Settings\DeleteUserForm`. It is in the Account tab of the settings page.

Staff also confirm their identity before they end a session, or all sessions, of another user. They do this in the Sessions tab of the internal user page. The table is `App\Livewire\DataTables\Internal\User\SessionDataTable`. It extends `App\Livewire\DataTables\SessionDataTable`, which checks `identityConfirmed()` in each end action.

If the person has not confirmed, the person goes to the identity confirmation page. This is the `password.confirm` route of Fortify. After the confirmation, the person returns to the page of the action. For the security actions of the settings page, this is the Security tab of the same area. For the staff session table, it is the Sessions tab of the user page. See [Routes and Access Areas](routing.md#how-a-tab-protects-its-content) and [Sessions](sessions.md).

For the three dialogs, a recent confirmation counts. The two staff dialogs return to the same internal page: the users index, or the user page. The user page can also be under a role, organization, department or branch. `DeleteUserForm` returns to the Account tab of the same area.

## Kit Methods

The kit has two confirmation methods, in the enum `App\Domain\User\Enums\ConfirmationMethod`:

| Method | Available when |
| --- | --- |
| Passkey | The passkeys feature is on, no impersonation is active, and the person at the browser has a passkey. |
| Password | The person at the browser has a password. |

The identity confirmation page shows only the methods that the person at the browser can use. If no method is available, the page says so.

During an impersonation, the impersonator gives the confirmation. The person at the browser is the impersonator, and the password method checks the password of the impersonator. A passkey belongs to one account, so it can only prove the impersonated user. So `App\Domain\User\Support\VerifyPasskey` answers 403 for a passkey confirmation during an impersonation. During an impersonation, an action that needs the passkey method cannot be confirmed. The identity confirmation page says that no method is available.

`StartImpersonation` and `StopImpersonation` call `IdentityConfirmation::forget()`. A confirmation never carries from one person to the other. `ImpersonateModal` checks the confirmation before `StartImpersonation` forgets it. `DeleteUserForm` answers 403 during an impersonation, so an impersonator cannot delete the account of the impersonated user.

## Use It in a Livewire Component

Use the trait `App\Livewire\Concerns\ConfirmsIdentity`. It gives two methods:

- `identityConfirmed()` returns true if the user has a fresh confirmation. If not, it sets a redirect to the identity confirmation page and returns false. Call it at the start of each sensitive action, and return if it is false.
- `ensureIdentityConfirmed()` does the same, but it throws the redirect response. Call it in `mount()`. Livewire does not run `$this->redirect()` for a component that mounts inside an update, such as a tab. A thrown response works there.

```php
public function mount(): void
{
    $this->ensureIdentityConfirmed();
}

public function regenerate(): void
{
    if (! $this->identityConfirmed()) {
        return;
    }

    // The sensitive work.
}
```

Check again in each sensitive action. The confirmation can time out while the page stays open, so the check in `mount()` is not enough.

Both methods take an optional method. Pass a case of a confirmation method to ask for a confirmation by that method:

```php
$this->ensureIdentityConfirmed(SsoConfirmationMethod::Sso);
```

The trait sets the session value url.intended to the Security tab of the current area. So the user returns there after the confirmation. Override `confirmationReturnUrl()` to return to another page. The internal session table does this, so staff return to the Sessions tab of the user page:

```php
protected function confirmationReturnUrl(): string
{
    return url()->query(Livewire::originalUrl(), ['tab' => 'sessions']);
}
```

`StatusModal` and `ImpersonateModal` return `Livewire::originalUrl()`, the page that holds the dialog.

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

The identity confirmation page takes an optional `?method=` query with the value of a method. The query only filters what the page shows. If the value matches no listed method, the page shows every available method. The query grants nothing. The action checks the method again.

## Add a Confirmation Method

Do not edit `ConfirmationMethod`. It is a kit file, and each pull from the kit then conflicts. Write an enum in the app instead. See [kit ADR-0029](adr/kit/0029-identity-confirmation-records-its-method.md).

A good example is a new sign-in with an identity provider outside the app, through Laravel Socialite, such as MyDigital ID. The same provider can be a sign-in method. See [Add a Method or a Result](sign-in-log.md#add-a-method-or-a-result).

1. Write a string-backed enum that implements `App\Domain\User\Contracts\Enums\IsConfirmationMethod`.
    - `available()` takes the person at the browser. It returns true if the person can use the method.
    - `view()` returns the name of the Blade view of the method.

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
    }
    ```

2. Write the view of the method. The identity confirmation page includes it, with the variable `$method`. The view gives the confirmation. For example, it holds a link to the identity provider:

    ```blade
    <a href="{{ route('sso.confirm') }}">{{ __('sso/confirm-identity.button') }}</a>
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
- The order of the list sets the primary method and the fallbacks. The identity confirmation page shows the methods in this order.
- A value must be unique across the listed enums. A clash throws an exception.
- A value must not hold a dot, because the value is part of a session key.
- An enum that is not in the list fails when it records a confirmation.

An action that needs this method passes it to the trait:

```php
if (! $this->identityConfirmed(SsoConfirmationMethod::Sso)) {
    return;
}
```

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

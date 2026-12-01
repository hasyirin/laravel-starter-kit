# Passkey Verify

`<x-passkey-verify>` is a button that signs the user in, or confirms the user, with a passkey. It asks the server for options, lets the browser check the passkey, and sends the result back.

```blade
<x-passkey-verify />
```

The button renders only when the browser supports passkeys, which `window.Passkeys.isSupported()` tells. In a browser without support, the preview is empty.

After a success, the page opens the `redirect` URL that the server sends. If the check fails, the component shows the error message under the button. If the user cancels, it shows no error.

## Event

If `event` is set, the component does not open the `redirect` URL after a success. It dispatches a browser event with that name instead. The event bubbles up from the component, so a parent element can listen for it.

```blade
<div x-on:passkey-confirmed="$el.dataset.confirmed = true">
    <x-passkey-verify options-route="passkey.confirm-options" submit-route="passkey.confirm" event="passkey-confirmed" />
</div>
```

## Layout

Without `compact`, the component shows a button as wide as its container. A divider with the `separator` text follows it. Use this layout before a form, so the divider separates the button from the form.

With `compact`, the divider comes first. A centred square button with a fingerprint icon follows it. A tooltip shows the `label`. Use this layout after a form, as on the login page.

```blade
<x-passkey-verify compact />
```

## Routes

`optionsRoute` and `submitRoute` are route names. The first gives the options for the browser. The second receives the result. The defaults are `passkey.login-options` and `passkey.login`.

```blade
<x-passkey-verify options-route="passkey.confirm-options" submit-route="passkey.confirm" />
```

## Texts

`label` is the text of the button, and the tooltip with `compact`. `loadingLabel` replaces it while the check runs. `separator` is the text in the divider. The defaults come from the `user/passkeys.verify` translation keys.

## Without a divider

If `separator` is `false`, the component draws no divider. Use this when the page draws its own dividers.

The identity confirmation form draws one divider between two confirmation methods. So its passkey method sets `separator` to `false`, and sets the texts with the `user/passkeys.confirm` keys. It also sets `event`, so `App\Livewire\Auth\IdentityConfirmationForm` continues after the check, on the page and in the dialog:

```html
<div x-on:passkey-confirmed="$wire.confirmPasskey()">
    <x-passkey-verify
        options-route="passkey.confirm-options"
        submit-route="passkey.confirm"
        :label="__('user/passkeys.confirm.button')"
        :loading-label="__('user/passkeys.confirm.loading')"
        :separator="false"
        event="passkey-confirmed"
    />
</div>
```

## Reference

### Props

| Prop           | Default                          | Description                                                                           |
| -------------- | -------------------------------- | ------------------------------------------------------------------------------------- |
| `optionsRoute` | `passkey.login-options`          | The route name that gives the passkey options.                                        |
| `submitRoute`  | `passkey.login`                  | The route name that receives the result.                                              |
| `label`        | `user/passkeys.verify.button`    | The text of the button, and of the tooltip with `compact`.                            |
| `loadingLabel` | `user/passkeys.verify.loading`   | The text while the check runs.                                                        |
| `separator`    | `user/passkeys.verify.separator` | The text in the divider. `false` draws no divider.                                    |
| `compact`      | `false`                          | Show the divider first, then a square icon button with a tooltip.                     |
| `event`        | `null`                           | The browser event to dispatch after a success, instead of opening the `redirect` URL. |

### Slots

The component has no slots.

### Attributes

The component does not pass other attributes to an element.

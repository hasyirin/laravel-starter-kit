# Next Version

This file lists the work for the kit changes that have no version yet. At the release, it gets the name of the version.

## A Form With a Secret Sends It by POST

Who: an app with its own form that has a password, a one-time code, a recovery code, or a token in it.

If a user submits a `wire:submit` form before Livewire starts, the browser sends the form itself. A form without a method sends a GET request. Each control with a `name` then goes into the URL, the browser history, and the server logs. So each form of the kit with a secret now has `method="POST"`. The browser then gets an error page, such as 405 or 419, and the secret stays out of the URL.

The new test `tests/Feature/Views/SecretFormsTest.php` reads every view in `resources/views`. It names each view with a form that has a secret field and no `method="POST"`. A secret field is a password input, a `<flux:otp>`, or a `wire:model` or `x-model` with password, token, secret, or recovery_code in its name.

Do:

1. Run `php artisan test --compact tests/Feature/Views/SecretFormsTest.php`.
2. Add `method="POST"` to each form in the views that the test names. For `<x-card.group form>`, add it to the group.
3. In a Livewire form, do not add `@csrf` or an `action`. Without them, a form that the browser sends by itself does nothing.

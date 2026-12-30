---
paths:
  - 'resources/views/**'
---

# Views

## Use short translation keys
Translate UI text with short keys from PHP files under `lang/en/`, such as `__('user/settings.user_information.updated')`, never JSON sentence keys. Put shared labels in `lang/en/common/` (`buttons.php`, `inputs.php`).

## Show by permission, never by role
Use `@can` to show or hide UI. Never use `@role`, `@hasrole`, or `@hasanyrole`. Staff change roles at runtime on the roles pages.

## Never use em dashes
Never write an em dash (`—` or `&mdash;`) in the frontend. Rewrite the sentence, or use a comma, colon, period, or parentheses instead.

## Cut secondary text that adds no information
Add a description, hint, or secondary label only when it tells the user something the heading and controls do not. Examples are a reason, a consequence, a next step, or what a feature does. Cut text that only repeats the heading. If a screen looks bare without it, fix the layout. If you are not sure, ask the user.

## Format dates and times for the user
Show a date or a time as text with `App\Domain\User\Support\Preferences::current()`: `date()`, `datetime()`, `time()`, or `timeWithSeconds()` for a moment, such as `created_at`. They use the time zone and the locale of the user. For a date-only value, such as a `date` cast or a birthday, use `calendarDate()`: it keeps the day as stored. Do not call `format()` on a Carbon in a view. In a mail to another user, use `Preferences::of($user)`.

## Clean HTML from users before you print it
Never print HTML that users wrote, such as the value of `<x-editor>`, with `{!! !!}` as it is. A script or an `onclick` attribute in it runs for every reader. Print it through `str($html)->sanitizeHtml()`. It keeps the formatting and removes scripts, event attributes, and `javascript:` links. See `docs/components/editor.md`.

## Send a form with a password, a code, or a token by POST
Give each form with a password, a one-time code, a recovery code, or a token `method="POST"`. This includes a form with `wire:submit` or `x-on:submit`, and `<x-card.group form>`. If the user submits a form before Livewire starts, the browser sends the form by itself. A GET request then puts each named control in the URL. Do not add `@csrf` or an `action` to a Livewire form, because the browser could then run a real action. `tests/Feature/Views/SecretFormsTest.php` checks the views. It finds only a password input, a `<flux:otp>`, and a model name with password, token, secret, or recovery_code in it. Check a form with another secret field yourself.

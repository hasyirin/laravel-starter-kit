# Languages

The app shows its text in English or in Malay. Each user picks a language, and a guest gets the language of their browser. `system.languages` in `config/system.php` lists the languages, each with its own name: `en` is English and `ms` is Bahasa Melayu.

The language is not the locale. The language sets the words. The locale (`users.locale`, `system.locales`) sets the format of dates and times. A user can read Malay text with English dates. See [kit ADR-0017](adr/kit/0017-language-is-separate-from-locale.md).

## Time Zones and Locales

The app keeps times in its own time zone, `app.timezone`. It is UTC by default. PostgreSQL stores times as `timestamptz`, and the `pgsql` connection uses the same time zone. So another `app.timezone` keeps working.

Pick a time zone without daylight saving. Times travel without an offset, so the hour that repeats when the clocks go back is ambiguous. Kit models read dates in the named zone of the app, so date math across daylight saving stays right.

Scheduled tasks run on the clock of `system.timezone`.

Each user has a time zone, a language, and a locale (`users.timezone`, `users.language`, `users.locale`). When a user has no time zone or locale yet, the app fills it from the browser. The browser locale must be in `system.locales`. Users change them in the Preferences tab of the settings page.

`config/system.php` sets the defaults and the lists:

- `system.timezone` is the default time zone.
- `system.locale` is the default locale.
- `system.locales` lists the locales that users can pick.

`<x-input.datetime>` shows times in the time zone of the user. `App\Domain\User\Support\Preferences` formats dates and times for the user with the formats of their locale.

## How the App Chooses the Language

`App\Http\Middleware\ResolveUserPreferences` sets the language of each web request. It takes the first of these that the app lists:

1. The language of the user, `users.language`.
2. The choice from the language switch, which the app keeps in the `language` cookie.
3. The first language of the browser.
4. The default, `system.language`. It takes its value from `APP_LOCALE`.

The app never uses a language that `system.languages` does not list. When the default is not in the list, the first listed language is the default.

A user without a language gets one on their first signed-in request, from step 2 or step 3. The app saves it without an audit entry. During impersonation, the app does not fill it, so the browser of the impersonator never sets the preferences of another user. The language switch also does not show during impersonation. A user who registers gets the language of the registration page.

`resources/js/app.js` sends the time zone and the languages of the browser in the `timezone` and `locale` cookies. It sets them after the first page loads, so that page does not have them. A signed-in user can lack a time zone, a locale, or a language. If the browser has not sent the cookies that fill them, the page gets the `browser-preferences` meta tag. Then `resources/js/app.js` sets the cookies and loads the page again once. So all parts of the page use the same values. A key in the session storage of the browser stops a second load when the browser blocks cookies. Guest pages do not load again.

## Where a User Changes the Language

- **The language switch**: `App\Livewire\Components\LanguageSwitch`. The auth pages show it under the form, with each language in its own name. The headers of the app, internal, and system areas show the short form before the notifications icon, for example EN and BM. `system.language_abbreviations` sets the short names, and a language without one shows its code in capitals.
- **The Preferences tab of the settings page**: the Language field, next to the time zone and the date and time format.

Both save the language of a signed-in user with an audit entry, and both keep it in the `language` cookie. So the login page shows the same language after the user logs out. Then the page loads again in the new language.

## Messages

An email, an SMS, or a notification uses the language of its recipient, not of the user who caused it. `User` implements `Illuminate\Contracts\Translation\HasLocalePreference`, so Laravel does this for every notification, also on the queue. A recipient without a listed language gets the default.

## Letters

A letter does not follow the language of the user who prints it. Its letter type sets the locale, and the language part of that locale sets the language of the letter. See [Letters](modules/letters.md).

## Add Text

Put each text in a PHP file under `lang/en`, with a short key, and add the same key to the file of every other language, such as `lang/ms`. `tests/Feature/Lang/ParityTest.php` fails when:

- a key is in one language only
- a translation has other placeholders than the English text, such as `:name`
- a translation is empty

`lang/ms.json` holds the Malay for the English sentences that packages use as keys: Flux, Fortify, Livewire, Laravel, and its passkeys package. Filament has its own Malay text. Do not put the text of the app in this file.

## Name the Fields in Validation Messages

A validation message names its field, for example "The department field is required". The names are in `attributes` of `lang/en/validation.php` and of the same file of every other language. Add each field that a form validates, with its key, such as `department_id`. The names reach every validator, also the Action classes of Fortify.

A form gives its own name only for a key that means another thing in another form, such as `type`. A Livewire form does this in `validationAttributes()`.

The audit log uses the names in `attributes` as labels for the fields of a change. Each column that the audit log records needs a name there, or from `auditFieldLabel()` of the model, in every language. If a column means nothing to a reader, leave it out of the log with `auditExcludedColumns()` of the model. `tests/Feature/Lang/AuditFieldNamesTest.php` fails if a field name is missing.

## Name the Models in the Audit Log

The audit log names the type of a record, for example "Letter". Each model that the audit log records needs a name in `subjects` of `lang/en/common/audit.php` and of the same file of every other language. `tests/Feature/Lang/AuditFieldNamesTest.php` fails if a subject name is missing.

## Write Malay

Use the `_Malay_` term of `GLOSSARY.md` for each glossary term. `.ai/rules/lang.md` gives the style: formal Malaysian usage, with common IT terms in English.

## Add a Language

1. Add the code and the own name of the language to `system.languages`. Add a short name to `system.language_abbreviations` if the code in capitals does not fit.
2. Copy `lang/en` to a folder with the code as its name, and translate each file.
3. Add a JSON file with the code as its name for the package sentences, like `lang/ms.json`.
4. Run the tests. `tests/Feature/Lang/ParityTest.php` checks every listed language.

## Use One Language

List one language in `system.languages`. The app then always uses it. The language switch and the Language field do not show.

## Docs Languages

The docs have their own list of languages in `system.docs.languages`. A language of the screens does not need a translation of the docs. See the Docs section of [Conventions](conventions.md#docs).

A module doc can have a translation in each docs language, as [Translations](conventions.md#translations) in Conventions describes.

# Next Version

This file lists the work for the kit changes that have no version yet. At the release, it gets the name of the version.

## The Feature Tests Run on PostgreSQL Too (#150)

Who: an app that changed `phpunit.xml` or the `pgsql` connection in `config/database.php`. Also an app with tests that pass on SQLite only.

The kit adds `phpunit.pgsql.xml`. It is a copy of `phpunit.xml` with other DB lines: it uses PostgreSQL and the fixed database `kit_tests`. Two tests in `tests/Feature/PhpunitTest.php` guard it. One fails when the two files differ in a line without `DB_`. The other fails when the file does not set each `DB_*` name that the `pgsql` connection reads. A new job `pgsql` in `.github/workflows/tests.yml` runs the feature tests with this file on PostgreSQL 18.

Do:

1. Copy each change of the app in `phpunit.xml` that is not a DB line to `phpunit.pgsql.xml`.
2. If the app reads more `DB_*` names in the `pgsql` connection of `config/database.php`, set each name in `phpunit.pgsql.xml`.
3. Run the feature tests on PostgreSQL, for example: `DB_HOST=127.0.0.1 DB_USERNAME=postgres DB_PASSWORD=postgres php artisan test --parallel --configuration=phpunit.pgsql.xml tests/Feature`. Use an empty database `kit_tests`.
4. Fix each test that passes on SQLite only. The kit fixed these 4 files in the same way:
   - `tests/Feature/Domain/Shared/Documentation/Sections/ErdTest.php` uses an SQLite connection of its own.
   - `tests/Feature/Domain/Shared/Documentation/Commands/GenerateDocsTest.php` compares with the connection from before the command.
   - `tests/Feature/Livewire/DataTables/Internal/Geography/PostcodeDataTableTest.php` runs its `PRAGMA` only on SQLite.
   - `tests/Feature/Domain/Shared/Common/Actions/PruneAuditLogTest.php` skips when the database refuses text that is not valid UTF-8.
5. If the app does not want the job, remove the `pgsql` job from `.github/workflows/tests.yml`. Then also remove `phpunit.pgsql.xml` and the two tests of `phpunit.pgsql.xml` in `tests/Feature/PhpunitTest.php`.

## A Form With a Secret Sends It by POST

Who: an app with its own form that has a password, a one-time code, a recovery code, or a token in it.

If a user submits a `wire:submit` form before Livewire starts, the browser sends the form itself. A form without a method sends a GET request. Each control with a `name` then goes into the URL, the browser history, and the server logs. So each form of the kit with a secret now has `method="POST"`. The browser then gets an error page, such as 405 or 419, and the secret stays out of the URL.

The new test `tests/Feature/Views/SecretFormsTest.php` reads every view in `resources/views`. It names each view with a form that has a secret field and no `method="POST"`. A secret field is a password input, a `<flux:otp>`, or a `wire:model` or `x-model` with password, token, secret, or recovery_code in its name.

Do:

1. Run `php artisan test --compact tests/Feature/Views/SecretFormsTest.php`.
2. Add `method="POST"` to each form in the views that the test names. For `<x-card.group form>`, add it to the group.
3. In a Livewire form, do not add `@csrf` or an `action`. Without them, a form that the browser sends by itself does nothing.

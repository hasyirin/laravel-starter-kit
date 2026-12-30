# Kit 1.0.0

This file lists the work for an app that pulls the kit up to kit-1.0.0. It covers the kit changes after commit c905fef0 of 1 December 2026. An app that pulled the kit before that commit first follows the older upgrade sections:

- [Existing Apps](../sessions.md#existing-apps) in Sessions
- [Upgrade](../sms.md#upgrade) in SMS
- [Pull This Change Into an App](../identity-confirmation.md#pull-this-change-into-an-app) and [Upgrade an App to the Dialog](../identity-confirmation.md#upgrade-an-app-to-the-dialog) in Identity Confirmation

The line "From:" names the first kit tag that has the change. Do the entries that are newer than the kit version of the app. See [Upgrades](README.md).

## Livewire 4.4.14 or Later (#138)

From: kit-1.0.0

Who: every app.

Livewire before 4.4.14 has a critical hole, GHSA-cj62-77f8-5j8p. A component with pagination lets an attacker run code on the server. Every data table and the notification bell of the kit have pagination. `composer.json` now needs livewire/livewire 4.4.14 or later.

An app can do this entry at once, before any merge from the kit. Then do steps 2 to 6 only.

Do:

1. Run `composer install` after the merge. If composer.lock has a merge conflict, keep the lock of the app with `git checkout --ours composer.lock`. Then run `composer update livewire/livewire --with-dependencies`.
2. Before any merge, run `composer require 'livewire/livewire:^4.4.14'` instead of step 1.
3. Run `composer audit`. Update each package that it lists, except openspout/openspout. The kit lock also updates eight other packages with security advisories. openspout stays on 4.x, because Filament needs that version and no 4.x release has the fix. The advisory is about the readers, and Filament uses only the writer.
4. Run `composer show livewire/livewire`. Make sure that the version is 4.4.14 or later.
5. Run `bun install` and `bun run build`. `resources/js/app.js` holds Livewire, so the assets must be built again after a Livewire update. If bun.lock has a merge conflict, keep the lock of the app with `git checkout --ours bun.lock` before `bun install`.
6. Deploy this change first, before other work.

## Two-Factor Code Confirms Identity (kit ADR-0035)

From: kit-0.1.0

Who: an app with its own confirmation method enum, its own identity confirmation views or lang lines, or a view that renders the identity confirmation form in a dialog. Also an app with code that uses methodAwaitingConfirmation or the `show` event of `IdentityConfirmationModal`.

Do:

1. Follow [Upgrade an App to the Two-Factor Code](../identity-confirmation.md#upgrade-an-app-to-the-two-factor-code).
2. If the app replaced the kit partials of the identity confirmation form, also add `resources/views/livewire/auth/partials/confirm-identity/password-or-two-factor.blade.php`, and the lang lines `auth/confirm-identity.use_two_factor` and `auth/confirm-identity.use_password`.

## Verification Pages and Disabled Navigation Items (#128, #129)

From: kit-0.1.0

Who: an app with its own navigation items, or its own copies of the navigation views or the verification views.

Do:

1. Follow [After You Pull the Disabled Items](../routing.md#after-you-pull-the-disabled-items).

## Update Script Keeps a Manual Maintenance Mode (#133)

From: kit-0.1.0

Who: an app that updates its server with `deploy/update.sh`.

Do:

1. Read the paragraph about the first run that pulls `deploy/maintenance.sh` in [Deployment](../../README.md#deployment).

## Staff Reset Two-Factor Authentication (#106)

From: kit-0.2.0

Who: every app.

Do:

1. Follow [Pull the Two-Factor Reset Into an App](../identity-confirmation.md#pull-the-two-factor-reset-into-an-app). It adds a permission to `config/system.php`, and the update seeders must run.

## Soft-Deleted Roles (#110)

From: kit-0.2.0

Who: every app.

Do:

1. Follow the steps in [Delete a Role](../modules/permission.md#delete-a-role). They run a new migration, and they change the queries of the app on the roles table.

## Initials of a User Are an Attribute

From: kit-0.2.0

Who: an app that calls `initials()` on a user.

Do:

1. Change each `$user->initials()` to `$user->initials`.

## Removed Lang Line common/inputs.otp_code

From: kit-0.2.0

Who: an app that uses the lang line common/inputs.otp_code. The kit removed it.

Do:

1. Use `common/inputs.two_factor_code` or `common/inputs.sms_code`, or add the line to the lang files of the app under another name.

## New Kit Tests Check the Code of the App

From: kit-0.2.0

Who: every app. Three kit tests read the classes of the app too, so app code can make them fail.

Do:

1. Run `php artisan test --compact tests/Feature/Livewire/ValidateAttributeTest.php`. If it fails, move the rules of each listed class from `#[Validate]` or `#[Rule]` to `rules()` or to the `validate()` call.
2. Run `php artisan test --compact tests/Feature/Domain/QueueAfterCommitTest.php`. If it fails, let each listed queued notification and each queued job that an Action class dispatches implement `Illuminate\Contracts\Queue\ShouldQueueAfterCommit`. The test also fails when an Action class imports a name from a Jobs namespace that is not a class. Correct or remove that import.
3. Run `php artisan test --compact tests/Feature/Livewire/Concerns/CanBeDisabledTest.php`. If it fails, call `$this->ensureEnabled();` in the `save()` method of each listed component.

## Navigation Badges, Colors, and Long Labels (#52, #61, #23)

From: kit-0.3.0

Who: an app with its own copies of the navigation views, `resources/js/app.js`, or `resources/css/app.css`.

Do:

1. Follow [After You Pull the Badges](../routing.md#after-you-pull-the-badges).
2. Follow [After You Pull the Long Labels](../routing.md#after-you-pull-the-long-labels).

## Audit Log Entries and Event Names (#26, #27, #116)

From: kit-0.3.0

Who: every app. `config/system.php` needs `system.audit.events`. An app with a subclass of `App\Livewire\DataTables\AuditLogDataTable` or `App\Livewire\Pages\Shared\AuditEntryModal` has more work.

Do:

1. Make sure that `system.audit.events` lists `LetterAuditEvent`. See the last paragraph of [Name an Event That Belongs to No Model](../conventions.md#name-an-event-that-belongs-to-no-model).
2. Follow [After You Pull the Audit Entries](../conventions.md#after-you-pull-the-audit-entries).
3. The kit table now calls `showsValues()` and `events()`. If a subclass of the table has its own method with one of these names for another purpose, rename that method. Then override `showsValues()` or `events()` only for the purpose that [Audit Log Labels](../conventions.md#audit-log-labels) gives.
4. The kit modal now calls `showsLetter()`. If a subclass of the modal has its own `showsLetter()` for another purpose, rename that method. Then override `showsLetter()` only as step 2 says.

## Staff Can Turn User Creation Off (#15)

From: kit-0.3.0

Who: an app with its own `system.features` list in `config/system.php`.

Do:

1. To keep the page where staff create users, add `Feature::UserCreation` to the list. See [Turn User Creation Off](../routing.md#turn-user-creation-off).

## Default Tab and Tab Dots (#24)

From: kit-0.3.0

Who: an app with a component that uses `InteractsWithTabs` and has its own `defaultTab()` method or `defaultTabSlug` property, or an app with its own copy of `resources/views/components/tabs/content.blade.php`.

Do:

1. Rename an own `defaultTab()` method or `defaultTabSlug` property that has another purpose. The trait now uses both names. See [The Default Tab](../components/tabs.md#the-default-tab).
2. Merge your copy of `resources/views/components/tabs/content.blade.php`. It now reads `defaultTabSlug` to show the default tab.

## Docs Languages (#55)

From: kit-0.4.0

Who: every app.

Do:

1. Make sure that `config/system.php` has `system.docs.languages`, for example `['en']`. Without it, `composer docs` and `composer docs:check` fail.
2. If the generated sections of the app docs must be in another language than English, put that language first in the list.
3. Run `composer docs` once. The permission matrix has a new column.

## Translated Module Docs Are Checked (#56)

From: kit-0.4.0

Who: an app with files in a folder of a docs language below `docs/modules`.

Do:

1. Run `composer docs:check`, and correct what it finds. See [Translations](../conventions.md#translations).

## Identity Confirmation Lasts 10 Minutes (#111)

From: kit-1.0.0

Who: every app.

Do:

1. Follow [Upgrade an App to the 10-Minute Confirmation](../identity-confirmation.md#upgrade-an-app-to-the-10-minute-confirmation).

## Tables of Kit Fixture Models Start With fixture_ (#137)

From: kit-1.0.0

Who: an app whose own tests use the fixture models in `tests/Fixtures/Models`.

Do:

1. In these tests, give each table that the test creates the name from the `Illuminate\Database\Eloquent\Attributes\Table` attribute of its fixture model, for example `fixture_invoices`.
2. Give each new table that a test creates a name that starts with fixture_. See `.ai/rules/tests.md`.

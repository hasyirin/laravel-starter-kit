# Laravel Starter Kit

A Laravel and Livewire starter kit. It starts from the official Laravel Livewire starter kit, and adds access areas, audit logs, letters, Word documents, and more. Apps built from it keep pulling its updates.

The [glossary](GLOSSARY.md) defines the terms, and [docs/adr/kit](docs/adr/kit) holds the decisions. Agent guidelines are in [AGENTS.md](AGENTS.md) and [.ai/rules](.ai/rules).

## Stack

- PHP 8.5+, Laravel 13
- Livewire 4, Flux and Flux Pro, Blaze
- Filament 5 components: actions, forms, infolists, notifications, schemas, tables, and widgets
- Fortify for authentication, with passkey support
- Spatie Activitylog for the audit log
- Spatie Media Library to attach files to Eloquent models
- Spatie Model States for workflows
- Spatie Permission for roles and permissions
- Spatie laravel-pdf with Browsershot and Puppeteer (headless Chrome) for letters, and FPDI
- PhpWord for Word documents
- hasyirin/laravel-actor, hasyirin/laravel-address, and hasyirin/laravel-running-number
- Laravel Horizon for Redis queues
- Saloon for calls to services
- PostgreSQL in production, SQLite for local work and tests
- Tailwind CSS 4, Vite (through Vite+), Leaflet for maps
- English and Malay language files
- Pest 5 with test impact analysis, and the Pest browser plugin with Playwright for browser tests
- PHPStan (Larastan) at level 10, Rector, Pint, the Vite+ linter and formatter, and Prettier for Blade
- Debugbar and Ray for local debugging
- Laravel Boost for AI-assisted development

## What the Kit Adds

### Users and Access

- **Routes** fall into four areas: `guest.php` for everyone, `app.php` for signed-in users, `internal.php` for staff (`/internal`, needs `internal.access`), and `system.php` for the tools that run the app (`/system`, needs `system.access`). `local.php` holds tools for developers that answer 404 outside the local environment. Each signed-in area has its own layout, navigation, dashboard, and settings page, and the app area shows a top bar by default. See [Routes and access areas](docs/routing.md) and [kit ADR-0009](docs/adr/kit/0009-the-area-that-runs-the-app-is-the-system-area.md).
- **After sign-in**, each sign-in step sends the user to the page they asked for, or else to the home page of their highest area. `system.app_home_route` sets the home page of the app area. See [After Login](docs/routing.md#after-login) and [kit ADR-0031](docs/adr/kit/0031-each-sign-in-step-goes-to-the-home-page-of-the-highest-area.md).
- **Features** that are on are listed in `system.features`, with their options in `system.feature_options`. Registration is off by default, and the SMS password reset needs phone verification and the password reset, or the app throws at boot. With cached routes, run `php artisan route:clear` after a change to the list. See [Registration](docs/routing.md#registration), [Turn User Creation Off](docs/routing.md#turn-user-creation-off), [Turn SMS Features Off](docs/sms.md#turn-sms-features-off), and [kit ADR-0016](docs/adr/kit/0016-the-kit-lists-its-features-in-one-place.md).
- **Roles and permissions** use Spatie Permission, and `config/system.php` defines the permissions. `PermissionSeeder` syncs the permissions with the config, and `RoleSeeder` only adds permissions to roles, so the changes that people make in production stay. A user with `bypass-authorization` passes every Gate check, and nobody can rename or delete a system role. See [Permissions](docs/modules/permission.md).
- **Profiles** (`App\Domain\User\Models\Profile`) are append-only snapshots of a user's placement, roles, and permissions. A user can have many profiles, and the newest one is active. A user has the roles and permissions of the active profile, plus any direct grants. See [Profiles](docs/modules/permission.md#profiles), [kit ADR-0002](docs/adr/kit/0002-profiles-are-append-only-snapshots.md), [kit ADR-0003](docs/adr/kit/0003-user-is-the-actor-with-a-profile-snapshot.md), and [kit ADR-0007](docs/adr/kit/0007-access-comes-from-the-active-profile-and-direct-grants.md).
- **Users are soft deleted.** A deleted user keeps the row but cannot sign in. Their email is free to register again, because the unique index on `users.email` covers only users that are not deleted.
- **Emails** are stored in lowercase, because Fortify compares them at login and password reset. So an address that differs only in case counts as taken.
- **Phone numbers** are on users, in E.164 format, and unique among users that are not deleted. A user verifies the number with a 6-digit SMS code, and can also reset the password with one. The `phone.verified` middleware stands next to `verified`, but a user with `bypass-authorization` passes both and needs no number. See [SMS](docs/sms.md) and [kit ADR-0013](docs/adr/kit/0013-every-user-verifies-a-phone-number.md).
- **SMS** goes through the kit's own channel, and each app adds one gateway for its SMS provider. Each SMS is an `SmsTemplate`, a line in the `sms` group of a lang file. For a +60 number, the channel refuses prohibited content, unless `system.sms.block_prohibited_content` is off. See [SMS](docs/sms.md), [Prohibited Content](docs/sms.md#prohibited-content), and [kit ADR-0014](docs/adr/kit/0014-the-kit-sends-sms-through-its-own-channel.md).
- **Sessions** are long-lived, the kit has no "remember me", and `user_sessions` holds a row for each session. A session ends after 30 idle days (`SESSION_LIFETIME`) or 90 days after the sign-in (`SESSION_MAX_DAYS`). Users and staff end sessions, and the app ends them when a password changes or is reset, and when a user is deleted or deactivated. See [Sessions](docs/sessions.md), [kit ADR-0024](docs/adr/kit/0024-a-session-belongs-to-the-person-at-the-browser.md), [kit ADR-0025](docs/adr/kit/0025-the-kit-keeps-its-own-table-of-sessions.md), and [kit ADR-0027](docs/adr/kit/0027-sessions-are-long-lived-and-the-kit-has-no-remember-me.md).
- **Identity confirmation** asks a user to prove who they are shortly before a sensitive action. Most actions ask in a dialog, and the action continues after the confirmation. The kit confirms with a password, a two-factor code, or a passkey. An app can hide the password (`system.identity_confirmation.password_unless`) and add its own methods in `system.identity_confirmation.methods`. Staff with `internal.controls.users.update-two-factor` reset the two-factor authentication of a user who lost their authenticator. See [Identity confirmation](docs/identity-confirmation.md), [kit ADR-0029](docs/adr/kit/0029-identity-confirmation-records-its-method.md), [kit ADR-0034](docs/adr/kit/0034-identity-confirmation-for-an-action-happens-in-a-dialog-and-the-action-continues.md), and [kit ADR-0035](docs/adr/kit/0035-a-two-factor-code-confirms-identity-and-an-app-can-hide-the-password.md).
- **Impersonation** needs `internal.controls.users.impersonate`, `internal.controls.users.update`, and identity confirmation. Nobody can impersonate themselves or a deleted or deactivated user, or start a second impersonation. Only a holder of `bypass-authorization` can impersonate another holder. Audit entries store the impersonator, and the session belongs to the impersonator. See [Impersonation](docs/sessions.md#impersonation), [Identity confirmation](docs/identity-confirmation.md), [kit ADR-0008](docs/adr/kit/0008-impersonation-keeps-the-impersonated-user-as-the-actor.md), and [kit ADR-0024](docs/adr/kit/0024-a-session-belongs-to-the-person-at-the-browser.md).
- **Deactivation** needs `internal.controls.users.update-status`. Staff give a reason and confirm their identity to deactivate a user, and confirm their identity to activate a user. A deactivated user cannot sign in, loses every session, and gets no password reset. See [Deactivation](docs/routing.md#deactivation) and [Identity confirmation](docs/identity-confirmation.md).

### Logs

- **Audit log** entries go to the `activity_log` table. Each entry records the changes to every column except the hidden ones, and an update records only the columns that the model held or wrote. The app keeps every audit entry, unless you set `AUDIT_RETENTION_DAYS`. See [Audit Log Retention](docs/database.md#audit-log-retention), [Transactions](docs/actions.md#transactions), [kit ADR-0006](docs/adr/kit/0006-log-every-column-except-hidden-ones.md), and [kit ADR-0022](docs/adr/kit/0022-an-update-audits-only-the-columns-that-the-model-held-or-wrote.md).
- **Actor**: the `actions` table records who did an action on a record, with the profile that was active then. `<x-act>` shows it. See [Act](docs/components/act.md) and [kit ADR-0003](docs/adr/kit/0003-user-is-the-actor-with-a-profile-snapshot.md).
- **Sign-in log** has one entry for each sign-in, failed sign-in, lockout, sign-out, impersonation start and stop, and session end and expiry. It never stores the email address of a failed sign-in, and it keeps entries for 365 days (`SIGN_IN_LOG_RETENTION_DAYS`). An app adds sign-in methods and results in its own enums, and `system.sign_in_log.methods` and `system.sign_in_log.results` must both exist. See [Sign-in log](docs/sign-in-log.md), [kit ADR-0026](docs/adr/kit/0026-one-sign-in-log-records-who-used-which-account.md), and [kit ADR-0028](docs/adr/kit/0028-apps-add-sign-in-methods-and-results-in-their-own-enums.md).
- **Message log** has one row for each email and SMS that leaves the app, and system administrators can resend a message. It counts the opens, clicks, and views of an email when `MAIL_TRACKING` is on, which is the default. `MESSAGE_RETENTION_DAYS` sets how long it keeps rows, and `RecordDeliveryReport` records the delivery reports of a provider. See [Messages](docs/messages.md), [Retention](docs/messages.md#retention), [Record a Delivery Report](docs/messages.md#record-a-delivery-report), [kit ADR-0010](docs/adr/kit/0010-only-a-signed-in-recipient-makes-a-view.md), and [kit ADR-0015](docs/adr/kit/0015-one-message-log-records-every-channel.md).
- **Intercept** sends every email and SMS to the signed-in user when `MAIL_INTERCEPT=true`. Use it on local or staging copies with real data, so no message reaches a real recipient. The intercept is always off in production. See [Messages](docs/messages.md#intercept) and [SMS](docs/sms.md#intercept).
- **API** lets API clients call `/api/v1` routes with API tokens, and the app calls services through Saloon connectors. The API log records each call in both directions and keeps rows for 365 days (`API_LOG_RETENTION_DAYS`). The API sends no CORS headers. See [API](docs/api.md), [CORS](docs/api.md#cors), [kit ADR-0019](docs/adr/kit/0019-the-kit-issues-its-own-api-tokens.md), [kit ADR-0020](docs/adr/kit/0020-one-api-log-records-both-directions.md), [kit ADR-0021](docs/adr/kit/0021-calls-to-services-go-through-saloon-connectors.md), and [kit ADR-0030](docs/adr/kit/0030-one-api-log-row-can-count-many-calls-without-a-valid-api-token.md).
- **Context** carries `trace_id` and `user_id` into every log line and queued job. Each request reuses a valid incoming `X-Request-Id` or gets a new trace ID, and the response returns it in `X-Request-Id`. See [Context and Trace ID](docs/conventions.md#context-and-trace-id).
- **Log files** are daily (`LOG_STACK=daily,daily-json`). The `daily-json` channel writes JSON files in storage/logs/json, and Vector ships them to OpenObserve. See [Ship logs with Vector](docs/vector.md).
- **Secrets stay out of stack traces.** A phone number, a password, a one-time code, and a password reset token are secrets. An API token, an SMS text, and an identity document number are secrets too. Each parameter whose value can be a real secret at run time has `#[\SensitiveParameter]`, so a stack trace does not show it.
- **Debug mode** is not allowed in production. If `APP_DEBUG=true` there, the app throws an exception at boot, so every request and Artisan command fails until you set `APP_DEBUG=false`. Requests get a plain 500 page, and the exception goes to the log.
- **Production guards**: in production, a password needs at least 12 characters, upper and lower case letters, numbers, and symbols. It also must not be in a known data leak. `DB::prohibitDestructiveCommands()` stops `db:wipe`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, and `migrate:rollback` there.

### Documents and Data

- **Letters** are PDFs that headless Chrome renders from Blade views. A letter source model uses `HasLetters`, and each letter type extends `LetterType` and is listed in `system.letters.types`. Letters get reference numbers, letterheads for each organization, and bundled fonts. See [Letters](docs/modules/letters.md), [kit ADR-0011](docs/adr/kit/0011-letters-render-from-blade-with-headless-chrome.md), [kit ADR-0012](docs/adr/kit/0012-letters-are-kit-records-that-print-declared-letter-data.md), and [kit ADR-0018](docs/adr/kit/0018-letters-bundle-their-fonts-in-one-folder-for-each-family.md).
- **Word documents** come from Word templates in the repository, which the app fills with PhpWord. The app gives the result as a Word file, or converts it to a PDF with LibreOffice or a Gotenberg service. See [Word Documents](docs/modules/word-documents.md) and [kit ADR-0032](docs/adr/kit/0032-word-documents-fill-repo-word-templates-and-convert-with-libreoffice.md).
- **Media** files go on a private `media` disk, and the `media.show` route serves them by the policy of their model. Media Library and Livewire take uploads up to 1 GB, so PHP `upload_max_filesize` and `post_max_size` must also allow this size. Media files follow the database transaction: a rollback removes the files of new media, and deleted media lose their files only after the commit. See [Stored Files](docs/components/file-upload.md#stored-files) and [kit ADR-0023](docs/adr/kit/0023-media-files-follow-the-database-transaction.md).
- **Organizations and geography**: staff manage organizations, with their departments and branches, and the geography data in internal controls. `OrganizationSeeder` creates the owner from `system.owner`, and `GeographySeeder` fills the bundled address data. `<x-address>` takes an address, and `<x-map>` takes a location on a Leaflet map. See [Geography Data](docs/database.md#geography-data), [Address](docs/components/address.md), and [Map](docs/components/map.md).
- **Malaysian defaults** come with the kit, and an app can change each one: `system.timezone` Asia/Kuala_Lumpur, `system.locale` en-MY, the languages en and ms, `system.country` MY, `system.sms.calling_codes` +60, and the Malaysian address data. See [Languages](docs/localization.md).
- **Time zones, languages, and locales**: the app keeps times in `app.timezone` (UTC by default), and PostgreSQL stores them as `timestamptz`. Another `app.timezone` keeps working, but pick one without daylight saving. Each user has a time zone, a language that sets the words, and a locale that sets the date and time format. See [Languages](docs/localization.md), [Time Zones and Locales](docs/localization.md#time-zones-and-locales), and [kit ADR-0017](docs/adr/kit/0017-language-is-separate-from-locale.md).
- **PostgreSQL** is the production database. Local work and tests use SQLite. The migrations need PostgreSQL or SQLite, because the users table uses a partial unique index, which MySQL and MariaDB do not support.

### Code Conventions

- **Domain folders** under `app/Domain` hold the models, factories, seeders, concerns, and Action classes. See [Domain Folders](docs/conventions.md#domain-folders).
- **Action classes** hold the business work: one class per operation that uses the `Actionable` trait and runs with `execute()`. Livewire components only validate, authorize, call an Action class, and show a toast or redirect. See [Action classes](docs/actions.md).
- **The base model**, `App\Domain\Shared\Common\Models\Model`, adds soft deletes and the audit log. A model that extends it needs an integer key, a `deleted_at` column, and a morph map entry. See [Base Model](docs/conventions.md#base-model) and [kit ADR-0006](docs/adr/kit/0006-log-every-column-except-hidden-ones.md).
- **Strict models** are on outside production. See [Strict Models](docs/conventions.md#strict-models).
- **Morph map** is enforced, so add each polymorphic model to the map in `EloquentServiceProvider`. See [Morph Map](docs/conventions.md#morph-map).
- **Policies** extend `App\Domain\Shared\Common\Policies\Policy`, which builds permission names from the policy's `$prefix` and class name. See [Policies](docs/conventions.md#policies).
- **Workflows** use Spatie Model States. A base state extends `App\Domain\Shared\Common\States\State`, and a transition class extends `App\Domain\Shared\Common\Transitions\Transition`. See [Workflows](docs/workflows.md).
- **Livewire components** extend `App\Livewire\Component`. Dialogs extend `App\Livewire\Modal` or `App\Livewire\RecordModal`, and tables extend `App\Livewire\DataTables\DataTable`. See [Livewire components](docs/livewire.md).
- **Livewire bundle**: `resources/js/app.js` holds Livewire, so layouts load it with `@livewireScriptConfig`, never `@livewireScripts`. Rebuild the assets after a Livewire update. See [kit ADR-0001](docs/adr/kit/0001-bundle-livewire-in-app-js.md).
- **UI components** in `resources/views/components` mostly build on Flux, and views use them before Flux components. Blaze optimizes them. Open `/docs/components` in the local environment for live examples. See [Components](docs/components/README.md).
- **Docs** in `docs/` follow the code. `composer docs` fills the generated sections. `composer test` fails when a section is out of date or a doc names code that does not exist. See [Docs](docs/conventions.md#docs).
- **Tests** use Pest syntax and run with test impact analysis. Browser tests in `tests/Browser` drive the app in Chromium through Playwright, for behavior that runs in JavaScript.
- **Code checks** are stricter: PHPStan runs at level 10 with extra Larastan checks and Livewire support, and Rector runs with Laravel and Pest rules. Vite+ lints the JavaScript and formats the JavaScript and CSS in `resources/`, and Prettier formats the Blade views and sorts their Tailwind classes.

### Environment and Tools

- **PHP 8.5** is the minimum version, instead of 8.3. See Requirements for the extensions.
- **Flux Pro** comes from `composer.fluxui.dev`. You need a Flux Pro license.
- **Filament 5 components** are installed. `resources/css/app.css` imports their styles, and `php artisan filament:upgrade` runs after each Composer autoload dump. The kit replaces the Filament notifications and bell components, so they print no broadcast channel while broadcasting is off.
- **Fonts** are Figtree and JetBrains Mono. Vite downloads them from Bunny Fonts at build time. The accent color is blue.
- **Debugbar** and **Laravel Boost** are dev dependencies. The Boost guidelines, skills, and MCP config are committed, and `composer update` keeps the guidelines and skills current with `php artisan boost:update`. `.ai/rules/index.md` maps file paths to the project rules in `.ai/rules/`.
- **Ray** is installed as a production dependency, so a `ray()` call left in the code does not break production. Ray is off in production.
- **Redis** is the default driver for session, cache, and queue. They share one Redis instance, so set its `maxmemory-policy` to `noeviction` or a `volatile-*` policy. Otherwise Redis can evict queued jobs when memory is full.
- **Horizon** runs the queues on four supervisors: default, media, audit, and mail. The dashboard at `/system/horizon` needs `system.horizon.view`. See [Horizon Queues](docs/supervisor.md#horizon-queues) and [Horizon](docs/routing.md#horizon).
- **`APP_DOMAIN`** is a new setting. It is available as `config('app.domain')`, and `APP_URL` is built from it.
- **HTTPS** is forced for all generated URLs, in every environment. Serve the app over HTTPS locally too.
- **Livewire config** is published to `config/livewire.php`.

## Requirements

- PHP 8.5+ with the `redis`, `exif`, `gd` (with WebP support), `bcmath`, `intl`, `pdo_pgsql`, `pdo_sqlite` (local work and tests), `zip`, `dom`, `xml`, `zlib`, `pcntl`, and `posix` extensions, plus the usual defaults such as `curl` and `fileinfo`. `php -r 'var_dump(gd_info()["WebP Support"]);'` prints `bool(true)` when GD has WebP.
- PostgreSQL in production
- Composer 2
- Node.js 22.18+, 24.11+, or 26+
- Bun
- Redis
- A Flux Pro license
- Chrome 131+ through Puppeteer, for letters. `composer setup` and the deploy scripts install it.
- poppler-utils and fontconfig, to run the tests that read PDF text and fonts
- LibreOffice or a Gotenberg service, only if the app converts Word documents to PDF
- Xdebug (optional), for test impact analysis

## Setup

1. Add your Flux Pro credentials. This creates `auth.json`, which git ignores:

   ```bash
   composer config http-basic.composer.fluxui.dev "<your-email>" "<your-license-key>"
   ```

2. Make sure Redis runs on `127.0.0.1:6379`, because the seeders in the next step use the cache. If Redis runs elsewhere, copy `.env.example` to `.env` and change the `REDIS_*` values first.

3. Install dependencies, create `.env`, generate the app key if `.env` has none, run migrations, seed the database, and create the storage links. This also installs Chromium for the browser tests and Chrome (chrome-headless-shell) for the letter PDFs, and builds assets:

   ```bash
   composer setup
   ```

   If you run `composer setup` again, it keeps the existing `APP_KEY`.

   Sign in as `admin@example.com` or `it@example.com`, with the password `password`. `admin@example.com` has the `system-admin` role, so it passes every check. `it@example.com` has no roles and no phone number. The app asks it to verify a phone number, and the SMS code goes to the log. Registration is off by default.

4. If Chromium does not start in the browser tests, install the system libraries that it needs. This uses `sudo` on Linux:

   ```bash
   bunx playwright install-deps chromium
   ```

5. If you serve the app from a different host, set `APP_DOMAIN` in `.env`.

6. If you use Junie, write its Boost MCP config. git ignores Junie's MCP config, because it holds local paths. The other Boost files are committed:

   ```bash
   php artisan boost:install
   ```

7. Install the image optimizers. The media library uses them to make converted images smaller. On Debian or Ubuntu:

   ```bash
   sudo apt install jpegoptim optipng pngquant gifsicle libavif-bin webp
   bun add -g svgo
   ```

8. Install poppler-utils and fontconfig, because the tests that read PDFs need them. LibreOffice is optional: install it to convert Word documents to PDF. On Debian or Ubuntu:

   ```bash
   sudo apt install libreoffice-writer-nogui poppler-utils fontconfig
   ```

   On macOS, run `brew install poppler fontconfig` and `brew install --cask libreoffice`, then set the LibreOffice binary in `.env`:

   ```dotenv
   WORD_SOFFICE_BINARY=/Applications/LibreOffice.app/Contents/MacOS/soffice
   ```

## Development

```bash
composer dev
```

This runs `php artisan dev`. It starts `php artisan serve`, Horizon, the Vite dev server, and Pail when the `pcntl` extension is on. Horizon runs instead of `queue:listen`, so restart its tab after you change job code.

To pull a new kit version into an app, follow [Upgrades](docs/upgrades/README.md).

## Quality Checks

| Command                | Description                                                                                                                 |
|------------------------|-----------------------------------------------------------------------------------------------------------------------------|
| `composer test`        | Clear the config cache, run `lint:check`, `types:check`, and `docs:check`, then run the Pest tests in parallel              |
| `composer lint`        | Fix code with Rector, Pint, the Vite+ linter and formatter, and Prettier                                                    |
| `composer lint:check`  | Check Pint, Rector, Vite+ linting and formatting, and Prettier without changes                                              |
| `composer types:check` | Run PHPStan (Larastan) at level 10                                                                                          |
| `composer docs`        | Fill the generated sections of the docs from the code                                                                       |
| `composer docs:check`  | Fail when a generated section is out of date or a doc names code that does not exist                                        |
| `composer ci:check`    | Run `composer test` with no process timeout, as CI does                                                                     |

`composer test` sets `XDEBUG_MODE=coverage`, then runs `php artisan test --tia --parallel`. With Xdebug installed, Pest runs only the tests that your changes affect. Without it, Pest runs all tests.

To run only the browser tests:

```bash
php artisan test --testsuite=Browser
```

The browser tests build no assets, so run `bun run build` after a change in `resources/`. The Playwright server keeps running after the tests finish. If you pipe the test output into another command, such as `tail`, the command waits until that server stops.

`composer lint` also removes `->only()` from tests, and `dump`, `dd`, and `ray` calls from `expect()` chains.

## Continuous Integration

`.github/workflows/tests.yml` runs on pushes to `main` and on pull requests, with PHP 8.5 and Node 26. It runs `composer setup` with `CACHE_STORE=array`, and installs the Playwright system libraries, poppler-utils, and libreoffice-writer-nogui. Then it runs `composer ci:check` with `LARAVEL_PDF_NO_SANDBOX=true`, and caches the Rector and PHPStan results.

`.github/dependabot.yml` updates the GitHub Actions each week, in one group, with a 5-day cooldown.

CI must install Flux Pro, so add your Flux credentials as repository secrets. Add them as Dependabot secrets too, so that Dependabot pull requests can also install Flux Pro. Each command asks for the value:

```bash
gh secret set FLUX_USERNAME
gh secret set FLUX_LICENSE_KEY
gh secret set FLUX_USERNAME --app dependabot
gh secret set FLUX_LICENSE_KEY --app dependabot
```

Pull requests from forks do not get these secrets, so their CI fails when Composer installs Flux Pro.

## Deployment

Set an SMS gateway before the app goes live. See [SMS](docs/sms.md).

The scripts in `deploy/` assume that the web server user is `www-data` and that the deploy user has `sudo`. `deploy/install.sh` and `deploy/update.sh` refuse to run as root, so run them as the deploy user.

To install on a new server, clone the repository and run `deploy/install.sh`. If `.env` is missing, the script copies `.env.example` to `.env` and stops. Fill in `.env`, add the Flux Pro credentials (Setup, step 1) or set `COMPOSER_AUTH`, and run the script again. It refuses to run if the database already has run migrations, because the full seed would undo the edits made in the Geography control. It creates `admin@example.com` and `it@example.com` with the password `password`. Change both passwords after the install.

Keep these processes running on the server:

- `php artisan horizon`, under a process monitor. For Supervisor, run `sudo deploy/supervisor/install.sh` once for each app, and `sudo deploy/supervisor/uninstall.sh` to remove it. On Laravel Cloud or Forge, add it as a background process instead. See [Run Horizon with Supervisor](docs/supervisor.md).
- The scheduler, every minute. Run it as `www-data` from the app folder, because `www-data` cannot write to a log file that another user created. Run `sudo crontab -u www-data -e`, and add a line such as `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. You can run it on more than one server. Each task in `routes/console.php` sits in the `onOneServer()` group, so only one server runs it, through a lock in the Redis cache. Put a new task in that group, unless each server must run it, such as a cleanup of local files. The tasks are:
  - `horizon:snapshot`, every 5 minutes.
  - Each day: the audit log, message log, API log, and sign-in log retention jobs, and the job that removes expired sessions.
  - Each day: `queue:prune-failed`, for failed jobs older than 7 days, and `auth:clear-resets`, for expired password reset tokens.
- Vector, to send the daily-json logs to OpenObserve. Run `sudo deploy/vector/install.sh` once for each app. It asks for the OpenObserve password or ingestion token. To remove the app, run `sudo deploy/vector/uninstall.sh`. See [Ship logs with Vector](docs/vector.md), [kit ADR-0004](docs/adr/kit/0004-one-vector-daemon-per-server-with-a-file-per-app.md), and [kit ADR-0005](docs/adr/kit/0005-write-values-into-the-vector-config.md).

To update, run `deploy/update.sh`. It stops when the branch has no upstream branch, or when the upstream branch is not a fast-forward from the server's code. Then it puts the app in maintenance mode, pulls the code, and installs dependencies. It builds assets, installs the Chrome that the letter PDFs need, migrates, and runs `UpdateSeeder`.

`deploy/update.sh` keeps the app in maintenance mode if it was down before the update. The marker file `storage/framework/update-in-progress` records the state of the app before an update that did not finish. It holds `up` or `down`. The script writes the marker before `php artisan down`, and removes it only at the end of a good run. Thus a rerun after a failed update restores the state from before the failed run.

| At start | The script does | At the end of a good run |
| --- | --- | --- |
| No marker, app up | Writes `up`, runs `php artisan down` | Runs `php artisan up`, removes the marker |
| No marker, app down | Writes `down`, runs no artisan command | Keeps the app down, prints how to bring it up, removes the marker |
| Marker exists | Keeps it, runs `php artisan down` only if the app is up | Restores the recorded state, removes the marker |

If the marker holds another value, the script stops before it puts the app in maintenance mode or pulls the code. Write `up` or `down` in the file, then run the script again. If `php artisan up` fails at the end, the marker stays, and the next run tries again.

The script sees maintenance mode only through the `file` driver, which is the default. With `APP_MAINTENANCE_DRIVER=cache`, it cannot see a manual maintenance mode, and the update brings the app up.

Before the pull, `deploy/update.sh` runs `git reset --hard`. This discards edits to tracked files on the server.

Both scripts read `APP_ENV` from `.env` through `deploy/env.sh`. If it is production, they install without the Composer dev dependencies. For any other value, such as staging, they install the dev dependencies, so seeders can use Faker. Both scripts stop before they install anything or put the app in maintenance mode when `.env` has no single valid `APP_ENV`. They also stop when the shell exports another value. See [kit ADR-0033](docs/adr/kit/0033-composer-dev-dependencies-follow-app-env-and-demo-seeders-run-outside-production.md).

On a server that is not production, debug mode is allowed, but both scripts print a warning. Error pages then show stack traces and request data, and Debugbar shows queries and session data to every visitor. Set `DEBUGBAR_ENABLED=false` to keep the debug error pages without Debugbar, and turn `APP_DEBUG` off when you are done.

On an existing server, the first `deploy/update.sh` run that pulls `deploy/env.sh` still runs the old script with `--no-dev`. A staging server gets the dev dependencies on the next update.

The first `deploy/update.sh` run that pulls `deploy/maintenance.sh` also still runs the old script, without the marker. If that run fails after the pull, it leaves the app down with no marker. The rerun then treats the app as down by hand. At the end, it prints how to bring the app up with `php artisan up`.

Both scripts put Chrome in `.cache/puppeteer` in the app folder. `RenderPdf` uses that folder when it exists, so the web server user finds the same Chrome. Letters also need a font package, such as fonts-liberation, and `LARAVEL_PDF_NO_SANDBOX=true` when Chrome runs as root or in a container. See [Server Setup](docs/modules/letters.md#server-setup).

The scripts do not install LibreOffice. If the app converts Word documents to PDF with it, run `sudo apt install libreoffice-writer-nogui`. A conversion that times out can leave a LibreOffice process running. See [Word Documents](docs/modules/word-documents.md#requirements).

`UpdateSeeder` runs from the pulled code, and seeds the permissions, the roles, and the classes in `system.update_seeders`. The demo seeders in `system.demo_seeders` run automatically only through `DatabaseSeeder`, outside production and testing, so never in `deploy/update.sh`. See [Update Data](docs/database.md#update-data) and [Demo Data](docs/database.md#demo-data).

`deploy/update.sh` also runs the two steps below, so run them by hand only when you deploy another way.

After each deploy:

1. Run `php artisan optimize`. It caches the config, events, routes, and views, so the app does not search `app/Domain` for listeners on each request.
2. Run `php artisan horizon:terminate`. Fast termination is on, so the process monitor starts a new Horizon with the new code right away. At the same time, the old workers finish their current jobs.

Check these before the first deploy:

- The app forces `https` URLs in every environment (`URL::forceHttps()` in `AppServiceProvider`). Serve the site over HTTPS, and set `APP_URL` to its `https://` address. The URLs of the `public` disk take their scheme from `APP_URL` (`config/filesystems.php`). Passkeys check the browser's origin against `https://` with the host and port of `APP_URL`.
- Behind a load balancer or a reverse proxy, set `TRUSTED_PROXIES` in `.env` to its address ([API](docs/api.md#trusted-proxies)). Otherwise every request has the proxy's IP address. The login rate limit counts per email and IP address, so it then locks out a user for everyone. The audit log then also stores the proxy's IP address.

## License

MIT

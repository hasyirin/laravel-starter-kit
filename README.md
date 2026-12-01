# Laravel Template

A personal starting point for new Laravel projects. It starts from the official Laravel Livewire starter kit, and adds packages and changes environment defaults.

## Stack

- PHP 8.5+, Laravel 13
- Livewire 4, Flux and Flux Pro, Blaze
- Filament 5 components: actions, forms, infolists, notifications, schemas, tables, and widgets
- Fortify for authentication, with passkey support
- Spatie Activitylog to log model and user activity
- Spatie Media Library to attach files to Eloquent models
- Spatie Model States for workflows
- Spatie Permission for roles and permissions
- Laravel Horizon for Redis queues
- Saloon for calls to services
- PostgreSQL in production, SQLite for local work and tests
- Tailwind CSS 4, Vite (through Vite+)
- Pest 5 with test impact analysis, and the Pest browser plugin with Playwright for browser tests
- PHPStan (Larastan) at level 10, Rector, Pint, the Vite+ linter and formatter, and Prettier for Blade
- Debugbar and Ray for local debugging
- Laravel Boost for AI-assisted development

## Differences From the Starter Kit

- **PHP 8.5** is the minimum version, instead of 8.3. The app needs the `bcmath` and `intl` extensions.
- **Flux Pro** comes from `composer.fluxui.dev`. You need a Flux Pro license.
- **Filament 5 components** are installed. `resources/css/app.css` imports their styles, and `php artisan filament:upgrade` runs after each Composer autoload dump. The kit replaces the Filament notifications and bell components, so they print no broadcast channel while broadcasting is off.
- **Fonts** are Figtree and JetBrains Mono. Vite downloads them from Bunny Fonts at build time. The accent color is blue.
- **Debugbar** and **Laravel Boost** are installed as dev dependencies. The Boost guidelines, skills, and MCP config are committed, and `composer update` keeps the guidelines and skills current with `php artisan boost:update`. The deploy scripts install the dev dependencies on a server whose `APP_ENV` is not production. The project rules for agents live in `.ai/rules/`, and `.ai/rules/index.md` maps file paths to them.
- **Ray** is installed as a production dependency, so a `ray()` call left in the code does not break production. Ray is off in production.
- **Debug mode** is not allowed in production. If `APP_DEBUG=true` there, the app throws an exception at boot, so every request and Artisan command fails until you set `APP_DEBUG=false`. Requests get a plain 500 page, and the exception goes to the log.
- **Spatie Activitylog** is installed. Its migration creates the `activity_log` table. Keep `ACTIVITYLOG_BUFFER_ENABLED` off. The buffer writes the audit entries when the request ends, also the entries of a transaction that rolled back. The app keeps every audit entry by default. To delete old entries, set `AUDIT_RETENTION_DAYS` to the number of days to keep. Each day, `ApplyAuditLogRetention` then writes the older entries to a JSON Lines file under `audit-log/`. The file goes on the `AUDIT_ARCHIVE_DISK` disk, which is `local` by default. Then the job deletes those entries from the table. If it cannot write the file, it deletes nothing. If the value is not a whole number of 1 or more, the job keeps every entry and logs a warning. One run moves at most 50,000 entries. If more are left, the job queues itself again with the same cutoff, so a large backlog clears in short runs. On a server that loses its files on each deploy, set `AUDIT_ARCHIVE_DISK` to a disk that keeps them, such as S3.
- **Spatie Media Library** is installed. Its migration creates the `media` table. It stores files on a private `media` disk (`storage/app/media`). The `media.show` route serves each file and its conversions. It serves them only to the users that the policy of the file's model lets view the file. `getUrl()` returns that route. Models get media through the kit's `HasMedia` contract and `InteractsWithMedia` trait, which make a `preview` of each image and take enum cases as collection names.
- **Upload limit** is 1GB for the media library and for Livewire temporary uploads. PHP `upload_max_filesize` and `post_max_size` must also allow this size.
- **PostgreSQL** is the production database. Local work and tests use SQLite. The migrations need PostgreSQL or SQLite, because the users table uses a partial unique index, which MySQL and MariaDB do not support.
- **Users are soft deleted.** Deleting an account keeps the row. A deleted user cannot log in. Their email is free to register again, because the unique index on `users.email` covers only users that are not deleted.
- **Phone numbers** are on users, in E.164 format, and unique among users that are not deleted. A user verifies the number with a 6-digit SMS code on the phone verification page, and the `phone.verified` middleware stands next to `verified`. A user who holds `bypass-authorization` passes both checks and needs no number. Users can also reset their password with an SMS code. The kit sends SMS through its own channel, and each app adds a gateway for its SMS provider. See [SMS](docs/sms.md), [kit ADR-0013](docs/adr/kit/0013-every-user-verifies-a-phone-number.md), and [kit ADR-0014](docs/adr/kit/0014-the-kit-sends-sms-through-its-own-channel.md).
- **Roles and permissions** use Spatie Permission. `config/system.php` defines the permissions. `PermissionSeeder` creates them and deletes the ones that are no longer in the config. `RoleSeeder` only adds permissions to roles, so the changes that people make in production stay. A user with the `bypass-authorization` permission passes every Gate check. The seeders create the system roles (`is_system`). Nobody can rename or delete a system role.
- **Profiles** (`App\Domain\User\Models\Profile`) record a user's organization, department, position, branch, roles, and permissions. A user can have many profiles, and the newest one is active. A user has the roles and permissions of their active profile, plus any given to the user directly. The role and permission checks and lists on a user, such as `hasRole()` and `getPermissionNames()`, count both. The `role()` and `permission()` query scopes count both too. The kit itself gives access only through profiles. So its user pages do not show a direct grant, and its audit log does not record one. See [kit ADR-0007](docs/adr/kit/0007-access-comes-from-the-active-profile-and-direct-grants.md). Profiles are snapshots: you cannot update or delete a profile. To change any of these values, create a new profile. `withEndedAt()` adds `ended_at`, the creation time of the user's next profile. The department, branch, and position must belong to the profile's organization, and the position must also belong to its department. Give a profile its roles and permissions before its first save, because they cannot change after that. You cannot delete a role that a profile has.
- **Emails** are stored in lowercase, because Fortify compares them at login and password reset. So an address that differs only in case counts as taken.
- **Policies** extend `App\Domain\Shared\Common\Policies\Policy`. It builds permission names from the policy's `$prefix` and class name. For example, `RolePolicy` has the prefix `internal.controls`, so it checks `internal.controls.roles.<ability>`.
- **Routes** fall into four areas: `guest.php` for everyone, `app.php` for signed-in users, `internal.php` for staff (`/internal`, needs `internal.access`), and `system.php` for the tools that run the app (`/system`, needs `system.access`). A fifth file, `local.php`, holds tools for developers that answer 404 outside the local environment. `routes/web.php` loads them all. After login, a user goes to the page they asked for, or else to the highest area they can open. Each area has its own layout, navigation, dashboard, and settings page. The settings page shows its parts as tabs: user information, preferences, security, and account. The app area can show its navigation in a top bar instead of a sidebar. See [Routes and access areas](docs/routing.md) and [kit ADR-0009](docs/adr/kit/0009-the-area-that-runs-the-app-is-the-system-area.md).
- **Sessions** are long-lived, and the kit has no "remember me". A session ends after 30 idle days (`SESSION_LIFETIME`) or 90 days after the sign-in (`SESSION_MAX_DAYS`). The kit keeps each session in its own table, `user_sessions`. Users end their own sessions on the security settings page, and staff end the sessions of a user. The sessions of a user also end when the user's password changes or is reset, and when the user is deleted. The session that made a password change stays. All sessions of a user also end when staff deactivate the user. See [Sessions](docs/sessions.md) and [kit ADR-0027](docs/adr/kit/0027-sessions-are-long-lived-and-the-kit-has-no-remember-me.md).
- **Redis** is the default driver for session, cache, and queue. They share one Redis instance, so set its `maxmemory-policy` to `noeviction` or a `volatile-*` policy. Otherwise Redis can evict queued jobs when memory is full.
- **Horizon** runs the queues. The `supervisor-default` supervisor works the `default` queue with 1 to 10 processes in production, or 1 to 3 elsewhere, and a 60-second timeout. It tries each job 3 times, 10 and 60 seconds apart, so a job that must not run twice sets `public $tries = 1`. Media library conversions go to their own `redis-media` connection (`MEDIA_QUEUE_CONNECTION`), where the `supervisor-media` supervisor runs 2 processes in production, or 1 elsewhere. Each has a 600-second timeout, 512 MB, and a lower CPU priority (`nice` 10). The audit log retention job, the API log retention job, and the sign-in log retention job run on a separate `redis-audit` connection (`AUDIT_QUEUE_CONNECTION`, `API_LOG_QUEUE_CONNECTION`, and `SIGN_IN_LOG_QUEUE_CONNECTION`). There the `supervisor-audit` supervisor runs 1 process with a 300-second timeout. One process means two retention runs never overlap. Workers restart every hour, and default workers also restart after 1,000 jobs. Environments without their own entry, such as staging, use the `*` entry. Keep each supervisor's `timeout` below its connection's `retry_after`, or a job can run twice. A test checks this. The dashboard at `/system/horizon` needs the `system.horizon.view` permission and keeps 24 hours of metrics. `composer dev` runs Horizon instead of `queue:listen`, so restart its tab after you change job code.
- **Message log** has one row for each email and SMS that leaves the app. A row holds the recipient, the status, and the record that the message is about. System administrators read it at `/system/logs/messages`, and they can resend a message. An app's own notification channel gets rows too. See [Messages](docs/messages.md) and [kit ADR-0015](docs/adr/kit/0015-one-message-log-records-every-channel.md).
- **API** lets API clients call `/api/v1` routes with an API token. A system administrator registers each API client at `/system/api-clients`, with allowed IP addresses, a rate limit, and API tokens with scopes. The app calls each service that it declares in `system.api.services` through a Saloon connector that extends `ServiceConnector`. The API log at `/system/logs/api` records each call in both directions. See [API](docs/api.md), [kit ADR-0019](docs/adr/kit/0019-the-kit-issues-its-own-api-tokens.md), [kit ADR-0020](docs/adr/kit/0020-one-api-log-records-both-directions.md), and [kit ADR-0021](docs/adr/kit/0021-calls-to-services-go-through-saloon-connectors.md).
- **Deactivation** lets staff with `internal.controls.users.update-status` deactivate and activate a user on the internal user page. To deactivate a user, staff give a reason and confirm their identity. To activate a user, they confirm their identity. See [Identity confirmation](docs/identity-confirmation.md). Nobody changes their own status. A deactivated user cannot sign in, loses every session, and gets no password reset. See [Routes and access areas](docs/routing.md).
- **Sign-in log** has one entry for each sign-in, failed sign-in, sign-out, impersonation start and stop, and session end and expiry. A deactivated user with a right password or a valid passkey sees "Your account is not active." and gets the result "account not active". A wrong password gets the normal message and the result "wrong password". The sign-in log never stores the email address of a failed sign-in. System administrators read it at `/system/logs/sign-ins`. Each user sees their own recent sign-ins on the security settings page. See [Sign-in log](docs/sign-in-log.md) and [kit ADR-0026](docs/adr/kit/0026-one-sign-in-log-records-who-used-which-account.md).
- **Identity confirmation** asks a user to prove who they are shortly before a sensitive action. Examples are a change to two-factor authentication, a passkey, or a session. The kit confirms with a passkey or a password. An app adds its own methods in enums of its own, such as a new sign-in with an identity provider. Each confirmation records its method, so an action can need one method. See [Identity confirmation](docs/identity-confirmation.md) and [kit ADR-0029](docs/adr/kit/0029-identity-confirmation-records-its-method.md).
- **Intercept** sends every email and SMS to the signed-in user when `MAIL_INTERCEPT=true`. Use it on local or staging copies with real data, so no message reaches a real recipient. If no user is signed in, an email goes to `MAIL_INTERCEPT_ADDRESS` and an SMS goes to `SMS_INTERCEPT_PHONE`. An SMS also goes there if the signed-in user has no phone number. If that value is empty too, the app drops the message. A queued message goes to the user who was signed in when the app queued it. During impersonation, the message goes to the impersonator. `SMS_INTERCEPT` follows `MAIL_INTERCEPT` unless you set it. The intercept is always off in production. See [SMS](docs/sms.md#intercept).
- **Context** carries `trace_id` and `user_id` into every log line and queued job, and the time zone and locale of the request as hidden values. Each request gets a trace ID, or reuses a valid incoming `X-Request-Id`, and the response returns it in `X-Request-Id`. Activity logged in queued jobs uses the `user_id` from Context as its causer. Each audit entry stores `trace_id` and, during impersonation, `impersonator_id` in its properties. An audit entry made in the process of a request also stores the IP address and the user agent of that request. They go into `ip_address` and `user_agent`. This includes an audit entry from a job on the `sync` connection. These two values stay on the request and do not go into Context. So an audit entry from a queue worker or a console command has neither. The app cuts the user agent to 512 characters.
- **Daily log files** replace the single log file (`LOG_STACK=daily`).
- **Secrets stay out of stack traces.** A phone number, a password, a one-time code, and a password reset token are secrets. An API token, an SMS text, and an identity document number are secrets too. Each parameter whose value can be a real secret at run time has `#[\SensitiveParameter]`, so a stack trace does not show it.
- **`APP_DOMAIN`** is a new setting. It is available as `config('app.domain')`, and `APP_URL` is built from it.
- **Livewire config** is published to `config/livewire.php`.
- **HTTPS** is forced for all generated URLs, in every environment. Serve the app over HTTPS locally too.
- **Models, factories, seeders, concerns, and Action classes** live in domain folders. A model's factory sits in the sibling `Factories` folder, for example `App\Domain\User\Factories\UserFactory`. The model links to its factory in `newFactory()`, and the factory links back with `$model`. Seeders extend `App\Domain\Shared\Common\Seeders\Seeder`. Action classes sit in group folders by topic, for example `App\Domain\User\Actions\Registration\RegisterUser`. Create a model with `php artisan make:model Domain/Billing/Models/Invoice`. Write its factory and seeder by hand, because `make:factory` and `make:seeder` still write to `database/`. The app registers the listeners in every `Listeners` folder and the Artisan commands in every `Commands` folder under `app/Domain` automatically, at any depth.
- **Action classes** hold the business work: one class per operation that uses the `Actionable` trait and runs with `execute()`. Livewire components only validate, authorize, call an Action class, and show a toast or redirect. See [Action classes](docs/actions.md).
- **Livewire components** extend `App\Livewire\Component`. Each one renders again on a `refresh` event, which a sender targets with `->to()`. A component with `CanBeDisabled` takes a `disabled` prop that the browser cannot change, and its actions call `ensureEnabled()`. `App\Livewire\Modal` and `App\Livewire\RecordModal` are the base classes for dialogs, and `App\Livewire\DataTables\DataTable` is the base class for tables. See [Livewire components](docs/livewire.md).
- **The base model**, `App\Domain\Shared\Common\Models\Model`, adds soft deletes and activity logging. It also checks the value of a route that binds it by an integer key. A value that is not a positive integer in the bigint range gives 404 without a query. The base model writes every model to the audit log, and the `activity_log.subject_id` column is a bigint. So a model that extends it needs an integer key. It also needs a `deleted_at` column and an entry in the morph map. The activity log stores the model as a polymorphic subject, so without that entry, creating, updating, deleting, or restoring it throws `ClassMorphViolationException`. The log records changes to every column, but not to the columns in `$hidden` and the others that [kit ADR-0006](docs/adr/kit/0006-log-every-column-except-hidden-ones.md) lists. Keep secrets in `$hidden`.
- **Strict models** are on outside production. Lazy loading, reading a missing attribute, or mass-assigning an attribute that is not fillable throws an exception.
- **Morph map** is enforced, and `user` maps to `App\Domain\User\Models\User`. Add each new polymorphic model to the map in `EloquentServiceProvider`. A model in a kit morph relation needs an integer key, because the polymorphic id columns of the kit tables are bigints. These tables are `actions`, `addresses`, `media`, `notifications`, `messages`, `api_calls`, `activity_log`, `letters`, `model_has_roles`, and `model_has_permissions`.
- **Blaze** optimizes the Blade components in `resources/views/components`.
- **UI components** in `resources/views/components` wrap Flux for forms: `<x-field>`, `<x-input>`, and `<x-input.number>`, `.password`, `.date`, `.time`, `.datetime`, and `.phone`. Views use them before Flux components. The date and time inputs use the locale of the user, and the phone input starts at the country `system.country` from `config/system.php`. See [Components](docs/components/README.md), or open `/docs/components` in the local environment for live examples.
- **Time zones, languages, and locales**: the app keeps times in its own time zone, `app.timezone` (UTC by default), and PostgreSQL stores them as `timestamptz`. The `pgsql` connection uses the app time zone too, so another `app.timezone` keeps working. Pick one without daylight saving: times travel without an offset, so the hour that repeats when the clocks go back is ambiguous. Scheduled tasks run on the clock of `system.timezone`. Kit models read dates in the named zone of the app, so date math across daylight saving stays right. Each user has a time zone, a language, and a locale (`users.timezone`, `users.language`, `users.locale`). The language sets the words of the app, and the locale sets the format of dates and times. See [Languages](docs/localization.md). When a user has no time zone or locale yet, the app fills it from the browser, if that locale is in `system.locales`. Users change them in the Preferences tab of the settings page. `system.timezone`, `system.language`, and `system.locale` in `config/system.php` set the defaults. `system.languages` and `system.locales` list the languages and the locales that users can pick. `<x-input.datetime>` shows times in the time zone of the user, and `App\Domain\User\Support\Preferences` formats dates and times for the user with the formats of their locale.
- **Tests** use Pest syntax and run with test impact analysis. Browser tests in `tests/Browser` drive the app in Chromium through Playwright. They cover behavior that runs in JavaScript. Examples are a tab switch that swaps only the content, a number input that shows separators, and an accordion card that opens when validation rejects a field inside it.
- **Code checks** are stricter. PHPStan runs at level 10 with extra Larastan checks and Livewire support. Rector runs with Laravel and Pest rules. Vite+ lints the JavaScript and formats the JavaScript and CSS in `resources/`. Prettier formats the Blade views and sorts their Tailwind classes.
- **Workflows** use Spatie Model States. A base state extends `App\Domain\Shared\Common\States\State`, which gives labels, colors, and the next states that a user can move to. It lists its steps in `configure()`. The kit builds that config once per state column and keeps it, so a flow with many states stays fast, also on Octane. A transition class extends `App\Domain\Shared\Common\Transitions\Transition`. It saves in a transaction. It fails when the state changed after the app loaded the model, or when a listener stopped the save. Callers check the `transition` policy ability before each step. A Livewire component runs a step with its own `transitionTo()`. The `exception()` hook of `App\Livewire\Component` shows a toast instead of an error page when a step fails, also a step inside an Action class. See [Workflows](docs/workflows.md).
- **Docs** in `docs/` follow the code. `php artisan docs:generate` fills each section between `<!-- generated:name -->` and `<!-- /generated:name -->` from the code, for example the permission matrix, the database diagram, and the rules that the test names state. It runs the migrations on an in-memory SQLite database. Then it runs only `PermissionSeeder`, `RoleSeeder`, and each seeder that extends `RoleSeeder`, so the matrix shows the roles of the app. Disks, queues, jobs, mail, and notifications are fake during the run, so it does not change real files or send messages. `composer test` fails when a section is out of date. It also fails when a doc names, in backticks, a file, class, translation key, permission, route, config key, table column, or environment variable that does not exist. See [Permissions](docs/modules/permission.md) and [Database](docs/database.md).

## Requirements

- PHP 8.5+ with the `phpredis`, `exif`, `gd` (with WebP support), `bcmath`, `intl`, `pdo_pgsql`, `pcntl`, and `posix` extensions. `php -r 'var_dump(gd_info()["WebP Support"]);'` prints `bool(true)` when GD has WebP.
- PostgreSQL in production
- Composer 2
- Node.js 22.18+, 24.11+, or 26+
- Bun
- Redis
- A Flux Pro license
- Xdebug (optional), for test impact analysis

## Setup

1. Add your Flux Pro credentials. This creates `auth.json`, which git ignores:

   ```bash
   composer config http-basic.composer.fluxui.dev "<your-email>" "<your-license-key>"
   ```

2. Make sure Redis runs on `127.0.0.1:6379`, because the seeders in the next step use the cache. If Redis runs elsewhere, copy `.env.example` to `.env` and change the `REDIS_*` values first.

3. Install dependencies, create `.env`, generate the app key if `.env` has none, run migrations, seed the database, create the storage links, install Chromium for the browser tests, and build assets:

   ```bash
   composer setup
   ```

   If you run `composer setup` again, it keeps the existing `APP_KEY`.

   Log in as `admin@example.com` (with the `system-admin` role) or `it@example.com` (no roles). Both have the password `password`.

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

## Development

```bash
composer dev
```

## Quality Checks

| Command                | Description                                                                                        |
|------------------------|----------------------------------------------------------------------------------------------------|
| `composer test`        | Clear the config cache, run `lint:check`, `types:check`, and `docs:check`, then run the Pest tests |
| `composer lint`        | Fix code with Rector, Pint, the Vite+ linter and formatter, and Prettier                           |
| `composer lint:check`  | Check Pint, Rector, Vite+ linting and formatting, and Prettier without changes                     |
| `composer types:check` | Run PHPStan (Larastan) at level 10                                                                 |
| `composer docs`        | Fill the generated sections of the docs from the code                                              |
| `composer docs:check`  | Fail when a generated section is out of date or a doc names code that does not exist               |
| `composer ci:check`    | Run `composer test` with no process timeout, as CI does                                            |

`composer test` runs the tests with test impact analysis (`--tia`). With Xdebug installed, Pest runs only the tests that your changes affect. Without it, Pest runs all tests.

To run only the browser tests:

```bash
php artisan test --testsuite=Browser
```

The browser tests build no assets, so run `bun run build` after a change in `resources/`. The Playwright server keeps running after the tests finish. If you pipe the test output into another command, such as `tail`, the command waits until that server stops.

`composer lint` also removes `->only()` from tests, and `dump`, `dd`, and `ray` calls from `expect()` chains.

## Continuous Integration

`.github/workflows/tests.yml` runs `composer ci:check` on pushes to `main` and on pull requests. It installs Chromium for the browser tests and caches the Rector and PHPStan results.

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

The scripts in `deploy/` assume that the web server user is `www-data` and that the deploy user has `sudo`.

To install on a new server, clone the repository and run `deploy/install.sh`. If `.env` is missing, the script copies `.env.example` to `.env` and stops. Fill in `.env`, add the Flux Pro credentials (Setup, step 1), and run the script again. It refuses to run if the database already has run migrations, because the full seed would undo the edits made in the Geography control. It creates `admin@example.com` and `it@example.com` with the password `password`. Change both passwords after the install.

Keep these processes running on the server:

- `php artisan horizon`, under a process monitor. For Supervisor, run `sudo deploy/supervisor/install.sh` once for each app. It adds the program APP_NAME-horizon to the Supervisor service of the server, next to the programs of other apps. See [Run Horizon with Supervisor](docs/supervisor.md). On Laravel Cloud or Forge, add it as a background process instead. Keep the stop timeout (`stopwaitsecs`, 3600 seconds) above the longest job timeout, which is 600 seconds for media conversions.
- The scheduler, every minute. Run it as `www-data` from the app folder, because `www-data` cannot write to a log file that another user created. Run `sudo crontab -u www-data -e`, and add a line such as `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. You can run it on more than one server. Each task in `routes/console.php` sits in the `onOneServer()` group, so only one server runs it, through a lock in the Redis cache. Put a new task in that group, unless each server must run it, such as a cleanup of local files. It takes the Horizon metric snapshots. Each day, it also starts the audit log retention job, the API log retention job, the sign-in log retention job, and the job that removes expired sessions. It also deletes the failed jobs older than 7 days (`queue:prune-failed`), and deletes the expired password reset tokens (`auth:clear-resets`).
- Vector, to send the daily-json logs to OpenObserve. Run `sudo deploy/vector/install.sh` once for each app. It adds the app to the Vector service of the server, next to the config of other apps, and the app gets its own stream. See [Ship logs with Vector](docs/vector.md).

To update, run `deploy/update.sh`. It puts the app in maintenance mode, pulls the code, and installs dependencies. Then it builds assets, installs the Chrome that the letter PDFs need, migrates, and runs `UpdateSeeder`.

Before the pull, `deploy/update.sh` runs `git reset --hard`. This discards edits to tracked files on the server.

Both scripts read `APP_ENV` from `.env` through `deploy/env.sh`. If it is production, they install without the Composer dev dependencies. For any other value, such as staging, they install the dev dependencies, so seeders can use Faker. Both scripts stop before they install anything or put the app in maintenance mode when `.env` has no valid `APP_ENV`. They stop in these cases. There is no `APP_ENV` line, or its value is empty. There is more than one `APP_ENV` line. The value has a character other than a letter, digit, dot, dash or underscore. The value has the wrong case, such as `Production`. The shell exports an `APP_ENV` that differs from `.env`. An empty exported `APP_ENV` also stops them.

On a server that is not production, debug mode is allowed, but both scripts print a warning. Error pages show stack traces and request data. Debugbar, which comes with the dev dependencies, shows queries and session data to every visitor. Set `DEBUGBAR_ENABLED=false` to keep the debug error pages without Debugbar. Turn `APP_DEBUG` off when you are done.

On an existing server, the first `deploy/update.sh` run that pulls `deploy/env.sh` still runs the old script, which uses `--no-dev`. A staging server gets the dev dependencies on the next update.

Both scripts put Chrome in `.cache/puppeteer` in the app folder. `RenderPdf` uses that folder when it exists, so the web server user finds the same Chrome.

`UpdateSeeder` seeds the permissions, then the roles, then the classes in `system.update_seeders`. To seed project data on each update, add the class to `system.update_seeders` in `config/system.php`. The script runs the seeders from the pulled code, so a seeder that you add in a release runs in that update. The first install also runs them, through `DatabaseSeeder`. Do not add `GeographySeeder`. See [Database](docs/database.md).

To seed demo data, add the seeder class to `system.demo_seeders` in `config/system.php`. `DatabaseSeeder` runs these classes last, and only when the app is not in production and not in testing. So they run on a first install in other environments and in `composer setup`. They never run in `deploy/update.sh`. A shared QA or demo server uses `staging`, not `testing`. A seeder that `DatabaseSeeder` or `UpdateSeeder` runs in production must not use Faker. This covers `fake()`, `$this->faker`, and a factory that uses Faker. Production has no Composer dev dependencies. Only the classes in `system.demo_seeders` can use Faker. To run a demo seeder that you added after the install, run `php artisan db:seed --class=` with the class name. See [Database](docs/database.md#demo-data).

`deploy/update.sh` also runs the two steps below, so run them by hand only when you deploy another way.

After each deploy:

1. Run `php artisan optimize`. It caches the config, events, routes, and views, so the app does not search `app/Domain` for listeners on each request.
2. Run `php artisan horizon:terminate`. Fast termination is on, so the process monitor starts a new Horizon with the new code right away. At the same time, the old workers finish their current jobs.

Check these before the first deploy:

- The app forces `https` URLs in every environment (`URL::forceHttps()` in `AppServiceProvider`). Serve the site over HTTPS, and set `APP_URL` to its `https://` address. The URLs of the `public` disk take their scheme from `APP_URL` (`config/filesystems.php`). Passkeys check the browser's origin against `https://` with the host and port of `APP_URL`.
- Behind a load balancer or a reverse proxy, set `TRUSTED_PROXIES` in `.env` to its address ([API](docs/api.md#trusted-proxies)). Otherwise every request has the proxy's IP address. The login rate limit counts per email and IP address, so it then locks out a user for everyone. The audit log then also stores the proxy's IP address.

## License

MIT

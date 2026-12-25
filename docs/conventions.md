# Conventions

These are the rules that every model, policy, and domain folder in the kit follows. Follow them in the code that you add to an app.

[Action Classes](actions.md), [Livewire Components](livewire.md), and [Workflows](workflows.md) have their own rules.

## Domain Folders

Models, factories, seeders, concerns, and Action classes live in domain folders under `app/Domain`. The factory of a model sits in the Factories folder next to its Models folder. For example, the factory of `App\Domain\User\Models\User` is `App\Domain\User\Factories\UserFactory`. The model links to its factory in `newFactory()`, and the factory links back with `$model`.

Seeders extend `App\Domain\Shared\Common\Seeders\Seeder`. Action classes sit in group folders by topic, for example `App\Domain\User\Actions\Registration\RegisterUser`.

Create a model with the Domain path:

```bash
php artisan make:model Domain/Billing/Models/Invoice
```

Write the factory and the seeder by hand. `make:factory` and `make:seeder` still write to the database folder, not to the domain.

The app registers two kinds of classes by itself, at any depth under `app/Domain`:

- Listeners in each Listeners folder. `bootstrap/app.php` passes these folders to `withEvents()`.
- Artisan commands in each Commands folder. `bootstrap/app.php` adds these folders to the console kernel.

So a new listener or command needs no registration. `php artisan optimize` caches the events, so the app does not scan the Listeners folders on each request. `deploy/update.sh` runs it. If you deploy another way, run it after each deploy.

## Base Model

`App\Domain\Shared\Common\Models\Model` adds soft deletes and the audit log. A model in a domain extends it.

The base model checks the value of a route that binds it by its key. A value that is not a positive integer in the bigint range gives 404 without a query.

A model that extends the base model needs three things:

- An integer key. The `activity_log.subject_id` column is a bigint.
- A `deleted_at` column.
- An entry in the [morph map](#morph-map).

The audit log records changes to every column, but not to the columns in `$hidden`. [Kit ADR-0006](adr/kit/0006-log-every-column-except-hidden-ones.md) lists the other columns that it leaves out. Keep secrets in `$hidden`.

An update audits only the columns that the model held or wrote. See [kit ADR-0022](adr/kit/0022-an-update-audits-only-the-columns-that-the-model-held-or-wrote.md).

## Strict Models

`EloquentServiceProvider` turns on strict models outside production. These three things then throw an exception:

- Lazy loading of a relation.
- Reading an attribute that the model does not have.
- Mass-assigning an attribute that is not fillable.

## Morph Map

The morph map is enforced. Add each new polymorphic model to the map in `EloquentServiceProvider`. The audit log stores a model as a polymorphic subject. So without an entry, creating, updating, deleting, or restoring the model throws `Illuminate\Database\ClassMorphViolationException`. The alias `user` maps to `App\Domain\User\Models\User`.

Query the audit log with `App\Domain\Shared\Common\Models\AuditEntry`, not with `Spatie\Activitylog\Models\Activity`. An app can remove a model from the map, but its old audit entries stay. `AuditEntry` loads no subject and no causer of such a type. Activity throws `Illuminate\Database\ClassMorphViolationException` instead. The audit pages show a gone subject as the type and the id, for example "Gone Model #5". They show a gone causer as no causer.

A model in a kit morph relation needs an integer key, because the polymorphic id columns of the kit tables are bigints. These tables are `actions`, `addresses`, `media`, `notifications`, `messages`, `api_calls`, `activity_log`, `letters`, `model_has_roles`, and `model_has_permissions`. [Database](database.md) lists the column pairs.

### After You Pull the Audit Entries

The kit audit tables and modals now load `AuditEntry`. An app that pulls them needs these steps:

1. In each closure of a table that extends `App\Livewire\DataTables\AuditLogDataTable`, name the record parameter `$record`, or type it `AuditEntry`. Filament gives a closure its record by the exact class. So `Activity $entry` throws `Illuminate\Contracts\Container\BindingResolutionException` on the first render.
2. In an app modal that extends `App\Livewire\Pages\Shared\AuditEntryModal` and shows the printed manual letter, override `showsLetter()` to return true. By default, only the modal of the system audit log shows it.

## Policies

A policy extends `App\Domain\Shared\Common\Policies\Policy`. It builds the name of a permission from the `$prefix` of the policy and the name of its class. For example, `RolePolicy` has the prefix internal.controls. So it checks the permission `internal.controls.roles.view` for the `view` ability.

Authorize by permission. Never authorize by the name of a role. A role is only a set of permissions that staff can change. See [Permissions](modules/permission.md).

## Context and Trace ID

Laravel Context carries values into the log lines and the queued jobs of a request. A hidden value goes into queued jobs, but not into log lines.

- `AddTraceIdToContext` sets `trace_id`. Each request gets a new trace ID, or reuses a valid incoming `X-Request-Id`. The response returns it in `X-Request-Id`. See [API](api.md) for the header on API errors.
- `AddUserToContext` sets `user_id` when Laravel authenticates a user. During impersonation, it also sets `impersonator_id`.
- `ResolveUserPreferences` adds the time zone and the locale of the request as hidden values.

An audit entry that a queued job makes uses the `user_id` from Context as its causer.

Each audit entry stores `trace_id` and, during impersonation, `impersonator_id` in its properties. An audit entry made in the process of a request also stores `ip_address` and `user_agent`. The app cuts the user agent to 512 characters. This includes an entry from a job on the `sync` connection.

These two values stay on the request, and they do not go into Context. So an audit entry from a queue worker or a console command has neither.

## Docs

The files in `docs/` follow the code. `php artisan docs:generate` fills each section between `<!-- generated:name -->` and `<!-- /generated:name -->` from the code. Examples are the permission matrix, the database diagram, and the rules that the test names state. Never edit text between the markers.

The command does this:

1. It swaps disks, queues, jobs, mail, and notifications for fakes, so it changes no real file and sends no message.
2. It runs the migrations on an in-memory SQLite database.
3. It runs `PermissionSeeder`, `RoleSeeder`, and each seeder that extends `RoleSeeder`. So the matrix shows the roles of the app.

`composer test` runs `composer docs:check`. It fails when a generated section is out of date. It also fails when a doc names, in backticks, a code name that does not exist. The check covers these names:

- a file, a folder, or a glob
- a class, or a method of a class
- a translation key
- a permission
- a route name
- a middleware alias
- a config key
- a table column
- an environment variable

Run `composer docs` to fill the sections again. See [Database](database.md), [Permissions](modules/permission.md), and the Docs section of [Workflows](workflows.md#docs).

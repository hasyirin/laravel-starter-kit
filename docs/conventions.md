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

## Audit Log Labels

The audit log names records, events, fields, and values. A model can change these names.

`auditLabel()` names one record. By default, it takes the `label`, `name`, `title`, or `email` of the record. `auditNameColumn()` is the column that the record filters search. By default, it is `name` when that column is fillable.

To name events, fields, and values, implement `App\Domain\Shared\Common\Contracts\Models\HasAuditLabels`:

```php
use App\Domain\Shared\Common\Contracts\Models\HasAuditLabels;
use App\Domain\Shared\Common\Models\Model;

class Permit extends Model implements HasAuditLabels
{
    public function auditEvents(): array
    {
        return ['approved' => (string) __('permit.events.approved')];
    }

    public function auditFieldLabel(string $field): ?string
    {
        return $field === 'code' ? (string) __('permit.reference') : null;
    }

    public function auditValueLabel(string $field, #[\SensitiveParameter] mixed $value): ?string
    {
        return $field === 'code' && $value === 'TMP' ? (string) __('permit.temporary') : null;
    }
}
```

A `null` result keeps the name of the kit. An event that `auditEvents()` does not list also keeps it. `auditValueLabel()` gets the stored value, and never `null`.

The audit log calls these methods on a new instance of the model class. So they also work for a deleted record. They cannot read the record. See [kit ADR-0036](adr/kit/0036-a-model-names-its-audit-entries-from-its-class-not-from-a-record.md). The methods must not fail, because a failure breaks the page of the audit log.

The audit log uses the first name that it finds, in this order:

- Event: the name from the model, then the events in `system.audit.events`, then `common/audit.events` for `created`, `updated`, `deleted`, and `restored`, then the description of the entry.
- Field: the name from the model, then `common/inputs`, then `attributes` of `lang/en/validation.php`, then the headline of the key.
- Value: the name from the model, then the label of the enum or the state. Then come yes or no, the name of the related record, a date, a date and time, the plain value, a list of rows with one line for each row, and JSON.

The log shows a field name from the model as you write it. So start it with a capital letter.

A field with a backed enum cast shows the `label()` of the case. A state field shows the label of the state. An unknown value, or an enum without `label()`, shows the stored value. A list of plain values shows the added and removed items as stored, without labels.

The search finds entries by the event names of a model. It finds a field or a value only as it is stored, not by its name. The event filter of a table does not offer these events by itself. Override `events()` on the table, and pass the morph alias to `AuditLog::events()`:

```php
protected function events(): array
{
    return AuditLog::events('permit');
}
```

By default, the changes column of an audit log table shows only the names of the changed fields. To show the old and the new value of each change in the row, override `showsValues()` on the table and return `true`. The row then shows at most 3 changes and the number of the others. It cuts a value after 40 characters. A long subject and a long value wrap. The entry modal still shows all changes and full values. If a table overrides `columns()`, it must keep the changes column of `parent::columns()`, or the option has no effect. The option adds one query per row for each changed field that points to another record. If a subclass of the audit log table already has a method `showsValues()`, rename it.

When you pull the audit labels into an app, enum and state fields show labels instead of stored values. The labels need no change in the app. If a subclass of the audit log table already has a method `events()`, rename it.

### Name an Event That Belongs to No Model

An export is one example of such an event. Name it in an enum of the app.

1. Write a string-backed enum that implements `IsAuditEvent`. Use the kit traits `EnumExtension` and `InteractsWithLabel`. It needs `label()` and `descriptionWithoutChanges()`. A null text keeps the text of the kit.

    ```php
    use App\Domain\Shared\Common\Concerns\Enums\EnumExtension;
    use App\Domain\Shared\Common\Concerns\Enums\InteractsWithLabel;
    use App\Domain\Shared\Common\Contracts\Enums\IsAuditEvent;
    use Spatie\Activitylog\Models\Activity;

    enum ExportAuditEvent: string implements IsAuditEvent
    {
        use EnumExtension, InteractsWithLabel;

        case Exported = 'exported';

        public function label(): string
        {
            return (string) __("export/audit.events.$this->value");
        }

        public function descriptionWithoutChanges(Activity $entry): ?string
        {
            $count = $entry->getProperty('count');

            if (! is_int($count)) {
                return null;
            }

            return (string) __('export/audit.exported', ['count' => $count]);
        }
    }
    ```

2. Add the class to `system.audit.events` in `config/system.php`.
3. Keep the names and the texts in a lang file of the app, in both `lang/en` and `lang/ms`.
4. Log the event with the value of the case:

    ```php
    activity()->event(ExportAuditEvent::Exported->value)->withProperties(['count' => $count])->log(ExportAuditEvent::Exported->value);
    ```

The system audit log shows the name and offers it in its event filter. The search finds the entry by the name.

The entry modal of the system audit log shows the text for an entry with no changed fields. Other entry modals show the name, but not the text. The text can hold details that not each reader may see. To show it in a modal of the app, override `descriptionWithoutChanges()` there and return `AuditLog::descriptionWithoutChanges()`.

Obey these limits:

- The text is plain. The page does not render HTML in it.
- Never change the value of a case that has stored entries.
- Each value must be unique in the listed enums. A clash throws an exception when the app uses the audit log.
- A case with the value of a generic event, such as `created`, renames that event in the rows and in the event filter of each audit table. A name from `auditEvents()` of a model still wins for the entries of that model.
- A model that logs its own events lists them in `auditEvents()`.

When you pull this kit change, check that `system.audit.events` exists and lists `LetterAuditEvent`. If the key is absent, the audit log pages fail. If the list does not hold `LetterAuditEvent`, a manual letter print shows the stored value. If the app put its text in the system `AuditEntryModal` of the kit, move the text to its enum. An app class can extend the system `AuditLogDataTable` or the system `AuditEntryModal` of the kit. If it has its own `events()` or `descriptionWithoutChanges()`, call the parent method there. Without that call, it hides the registered names or texts. Its `descriptionWithoutChanges()` needs the return type `?string`.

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

`system.docs.languages` lists the languages of the docs. It is separate from `system.languages`, which lists the languages of the screens. The first language in the list is the main docs language. A section can name its language in its marker, for example `<!-- generated:permission-matrix language="ms" -->`. A section without a language uses the main docs language, and never the language of the app. The command fails for a language that is not in the list. See [kit ADR-0037](adr/kit/0037-the-docs-have-their-own-list-of-languages.md).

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

### Translations

A module doc can have a translation in each docs language except the main one. The main file is in `docs/modules`, for example `docs/modules/permission.md`. A translation has the same file name, in a folder below `docs/modules` with the code of the language as its name. A Malay translation of the permissions doc is then modules/ms/permission.md. Any other folder below `docs/modules` does not hold translations. A folder below a language folder does not hold translations either.

To add a translation:

1. Add the language to `system.docs.languages`.
2. Copy the main file to the folder of the language.
3. Add the language attribute to each marker in the copy, for example language="ms".
4. Add the languages section under the title of the main file and of the copy. The command fills it with a link to each version of the file. The section stays empty while the file has no translation.
5. Correct each relative link in the copy, because the copy is one folder deeper. For example, a link to letters.md becomes a link to ../letters.md.
6. Translate the text. Keep each heading at its level.
7. Run `composer docs`. If your app has no such script, run `php artisan docs:generate`.

The markers of the languages section in the main file and in a Malay copy:

```markdown
<!-- generated:languages -->
<!-- /generated:languages -->

<!-- generated:languages language="ms" -->
<!-- /generated:languages -->
```

The main file is the source of truth. Change the main file first, and then change each translation. A translation is optional for each file, and a file without one gets no message. Do not translate the test names in a test-rules section or the names in backticks. They stay as they are.

`php artisan docs:generate` and `composer docs:check` check each translation. They fail when:

- the translation has no main file
- a marker in the translation does not name the language of its folder
- the headings and generated sections differ from the main file in number, order, heading level, section name, or options, apart from the language attribute
- the translation, or a main file with a translation, has no languages section
- a relative link in the translation leads to no file or folder

An app that already has files in a folder with the code of a docs language gets these checks after it pulls the kit.

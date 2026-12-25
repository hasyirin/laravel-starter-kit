<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Support;

use App\Domain\Shared\Api\Models\ApiClient;
use App\Domain\Shared\Common\Contracts\Enums\IsAuditEvent;
use App\Domain\Shared\Common\Contracts\Models\HasAuditLabels;
use App\Domain\Shared\Common\States\State;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Preferences;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use ReflectionMethod;
use ReflectionNamedType;
use SensitiveParameter;
use Spatie\Activitylog\Enums\ActivityEvent;
use Spatie\Activitylog\Models\Activity;

class AuditLog
{
    public const string NO_CAUSER = 'none';

    private const int RECORD_LIMIT = 50;

    private const array NAME_ATTRIBUTES = ['label', 'name', 'title', 'email'];

    private const array DATE_CASTS = ['date', 'immutable_date'];

    private const array DATETIME_CASTS = ['datetime', 'immutable_datetime', 'custom_datetime', 'immutable_custom_datetime', 'timestamp'];

    /**
     * @return Collection<string, mixed>
     */
    public static function context(): Collection
    {
        return collect([
            'impersonator_id' => context()->get('impersonator_id'),
            'trace_id' => context()->get('trace_id'),
            'ip_address' => request()->attributes->get('ip_address'),
            'user_agent' => request()->attributes->get('user_agent'),
        ])->filter(fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  Builder<Activity>  $query
     */
    public static function search(Builder $query, string $search): void
    {
        $term = str($search)->trim()->lower()->value();

        $events = self::eventsMatching(collect(self::events())->union(self::registeredEvents())->all(), $term);

        $types = collect(Relation::morphMap())
            ->keys()
            ->filter(fn (string $type): bool => str(self::typeLabel($type))->lower()->contains($term));

        $modelEvents = collect(Relation::morphMap())
            ->filter(fn (string $class): bool => is_subclass_of($class, HasAuditLabels::class))
            ->map(fn (string $class, string $type): Collection => self::eventsMatching(self::modelEvents($type), $term))
            ->filter(fn (Collection $events): bool => $events->isNotEmpty());

        $query->where(function (Builder $query) use ($events, $types, $term, $modelEvents): void {
            $query
                ->whereIn('event', $events)
                ->orWhereIn('subject_type', $types)
                ->orWhereHasMorph('causer', [User::class, ApiClient::class], fn (Builder $causer): Builder => $causer->whereLike('name', "%$term%"))
                ->orWhereLike(new Expression('CAST(attribute_changes AS TEXT)'), "%$term%");

            $modelEvents->each(fn (Collection $events, string $type): Builder => $query->orWhere(fn (Builder $query): Builder => $query
                ->where('subject_type', $type)
                ->whereIn('event', $events)));
        });
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array<array-key, mixed>  $dates
     */
    public static function between(Builder $query, array $dates): void
    {
        $timezone = Preferences::current()->timezone;
        $from = self::date($dates['from'] ?? null, $timezone);
        $until = self::date($dates['until'] ?? null, $timezone);

        if ($from instanceof CarbonImmutable) {
            $query->where('created_at', '>=', $from->startOfDay()->setTimezone(config()->string('app.timezone')));
        }

        if ($until instanceof CarbonImmutable) {
            $query->where('created_at', '<=', $until->endOfDay()->setTimezone(config()->string('app.timezone')));
        }
    }

    public static function date(mixed $value, ?string $timezone = null): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^[1-9]\d{3}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array<array-key, mixed>  $data
     */
    public static function causedBy(Builder $query, array $data): void
    {
        $type = $data['type'] ?? null;

        if (! is_string($type) || $type === '') {
            return;
        }

        if ($type === self::NO_CAUSER) {
            $query->whereNull('causer_type');

            return;
        }

        $query->where('causer_type', $type);

        if (filled($data['ids'] ?? null)) {
            $query->whereIn('causer_id', self::ids($data));
        }
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array<array-key, mixed>  $data
     */
    public static function about(Builder $query, array $data): void
    {
        $type = $data['type'] ?? null;

        if (! is_string($type) || $type === '') {
            return;
        }

        $query->where('subject_type', $type);

        if (filled($data['ids'] ?? null)) {
            $query->whereIn('subject_id', self::ids($data));
        }
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array<array-key, mixed>  $data
     */
    public static function impersonatedBy(Builder $query, array $data): void
    {
        if (filled($data['ids'] ?? null)) {
            $ids = self::ids($data);

            if ($ids === []) {
                $query->whereIn('properties->impersonator_id', []);

                return;
            }

            $query->where(function (Builder $query) use ($ids): void {
                collect($ids)->each(fn (int $id): Builder => $query->orWhereJsonContains('properties->impersonator_id', $id));
            });

            return;
        }

        if (($data['only'] ?? false) === true) {
            $query->whereNotNull('properties->impersonator_id');
        }
    }

    /**
     * @return array<string, string>
     */
    public static function causerTypes(): array
    {
        return Activity::query()
            ->whereNotNull('causer_type')
            ->distinct()
            ->orderBy('causer_type')
            ->pluck('causer_type')
            ->filter(fn (mixed $type): bool => is_string($type))
            ->mapWithKeys(fn (string $type): array => [$type => self::typeLabel($type)])
            ->put(self::NO_CAUSER, (string) __('common/audit.none'))
            ->all();
    }

    public static function nameColumn(mixed $type): ?string
    {
        $model = self::modelOf($type);

        if (! $model instanceof Model || ! method_exists($model, 'auditNameColumn')) {
            return null;
        }

        $column = $model->auditNameColumn();

        return is_string($column) ? $column : null;
    }

    /**
     * @return array<array-key, string>
     */
    public static function records(mixed $type, string $search): array
    {
        $column = self::nameColumn($type);

        if ($column === null) {
            return [];
        }

        return self::recordQuery($type)
            ->whereLike($column, "%$search%")
            ->orderBy($column)
            ->limit(self::RECORD_LIMIT)
            ->get()
            ->mapWithKeys(fn (Model $record): array => self::nameEntry($record))
            ->all();
    }

    /**
     * @param  array<array-key, mixed>  $ids
     * @return array<array-key, string>
     */
    public static function recordNames(mixed $type, array $ids): array
    {
        if (self::nameColumn($type) === null) {
            return [];
        }

        /** @var Model $model */
        $model = self::modelOf($type);

        $keys = collect($ids)
            ->filter(fn (mixed $id): bool => ModelKey::valid($model, $id))
            ->values();

        if ($keys->isEmpty()) {
            return [];
        }

        return self::recordQuery($type)
            ->whereKey($keys)
            ->get()
            ->mapWithKeys(fn (Model $record): array => self::nameEntry($record))
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function events(?string $type = null): array
    {
        $registered = self::registeredEvents();

        return collect(ActivityEvent::cases())
            ->mapWithKeys(fn (ActivityEvent $event): array => [$event->value => $registered[$event->value] ?? (string) __("common/audit.events.$event->value")])
            ->replace(self::modelEvents($type))
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function registeredEvents(): array
    {
        return self::registered()
            ->map(fn (IsAuditEvent $event): string => self::plainLabel($event->label()))
            ->all();
    }

    public static function descriptionWithoutChanges(Activity $entry): ?string
    {
        return self::registered()->get($entry->event ?? '')?->descriptionWithoutChanges($entry);
    }

    public static function eventLabel(Activity $entry): string
    {
        $event = $entry->event ?? '';

        return self::events($entry->subject_type)[$event]
            ?? self::registeredEvents()[$event]
            ?? $entry->description;
    }

    public static function typeLabel(string $type): string
    {
        $key = "common/audit.subjects.$type";

        if (! trans()->has($key)) {
            return str($type)->headline()->value();
        }

        return (string) __($key);
    }

    public static function subjectLabel(Activity $entry): string
    {
        if ($entry->subject_type === null) {
            return '';
        }

        return self::typeLabel((string) $entry->subject_type).' '.(self::recordName($entry->subject) ?? '#'.$entry->subject_id);
    }

    public static function causerName(Activity $entry): ?string
    {
        if (! $entry->causer instanceof User && ! $entry->causer instanceof ApiClient) {
            return null;
        }

        return $entry->causer->name;
    }

    public static function impersonatorName(Activity $entry): ?string
    {
        $id = $entry->getProperty('impersonator_id');

        if ($id === null) {
            return null;
        }

        $name = User::withTrashed()->whereKey($id)->value('name');

        return is_string($name) ? $name : null;
    }

    public static function summary(Activity $entry): string
    {
        return collect([
            self::eventLabel($entry),
            self::causerName($entry),
            Preferences::current()->datetime($entry->created_at),
        ])
            ->filter()
            ->implode(' · ');
    }

    public static function fieldLabel(string $field, ?Model $model = null): string
    {
        $label = $model instanceof HasAuditLabels ? $model->auditFieldLabel($field) : null;

        if ($label !== null) {
            return $label;
        }

        $key = collect(["common/inputs.$field", "validation.attributes.$field"])->first(fn (string $key): bool => trans()->has($key));

        if ($key === null) {
            return str($field)->replaceEnd('_id', '')->headline()->value();
        }

        return str((string) __($key))->ucfirst()->value();
    }

    /**
     * @return Collection<int, string>
     */
    public static function fieldLabels(Activity $entry): Collection
    {
        [$old, $new] = self::changeSets($entry);
        $model = self::subjectModel($entry);

        return self::fieldsOf($old, $new)->map(fn (string $field): string => self::fieldLabel($field, $model));
    }

    /**
     * @return Collection<int, array{field: string, old: string, new: string}>
     */
    public static function changes(Activity $entry): Collection
    {
        [$old, $new] = self::changeSets($entry);
        $model = self::subjectModel($entry);

        return self::fieldsOf($old, $new)
            ->map(fn (string $field): array => self::change($model, $field, $old[$field] ?? null, $new[$field] ?? null));
    }

    public static function attributeLabel(Model $record): ?string
    {
        $attribute = collect(self::NAME_ATTRIBUTES)->first(fn (string $attribute): bool => $record->hasAttribute($attribute));

        if ($attribute === null) {
            return null;
        }

        $name = $record->getAttribute($attribute);

        if (! is_scalar($name)) {
            return null;
        }

        return (string) $name;
    }

    /**
     * @return Collection<string, string>
     */
    public static function values(Activity $entry, string $property): Collection
    {
        $values = $entry->getProperty($property);

        return collect(is_array($values) ? $values : [])
            ->mapWithKeys(fn (#[SensitiveParameter] mixed $value, int|string $key): array => [
                self::fieldLabel((string) $key) => is_scalar($value) ? (string) $value : (string) json_encode($value),
            ]);
    }

    /**
     * @return array{0: array<array-key, mixed>, 1: array<array-key, mixed>}
     */
    private static function changeSets(Activity $entry): array
    {
        $changes = $entry->attribute_changes?->toArray() ?? [];

        return [
            is_array($changes['old'] ?? null) ? $changes['old'] : [],
            is_array($changes['attributes'] ?? null) ? $changes['attributes'] : [],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $old
     * @param  array<array-key, mixed>  $new
     * @return Collection<int, string>
     */
    private static function fieldsOf(#[SensitiveParameter] array $old, #[SensitiveParameter] array $new): Collection
    {
        return collect($new)
            ->union($old)
            ->keys()
            ->map(fn (int|string $field): string => (string) $field);
    }

    /**
     * @return array{field: string, old: string, new: string}
     */
    private static function change(?Model $model, string $field, #[SensitiveParameter] mixed $old, #[SensitiveParameter] mixed $new): array
    {
        if (self::isList($old) && self::isList($new)) {
            $old = collect($old);
            $new = collect($new);

            return [
                'field' => self::fieldLabel($field, $model),
                'old' => $old->diff($new)->implode(', '),
                'new' => $new->diff($old)->implode(', '),
            ];
        }

        $names = self::relatedNames($model, $field, [$old, $new]);

        return [
            'field' => self::fieldLabel($field, $model),
            'old' => self::format($model, $field, $old, $names),
            'new' => self::format($model, $field, $new, $names),
        ];
    }

    /**
     * @phpstan-assert-if-true list<scalar>|null $value
     */
    private static function isList(#[SensitiveParameter] mixed $value): bool
    {
        return $value === null || (is_array($value) && array_is_list($value) && collect($value)->every(fn (#[SensitiveParameter] mixed $item): bool => is_scalar($item)));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<int, int>
     */
    private static function ids(array $data): array
    {
        return collect(is_array($data['ids'] ?? null) ? $data['ids'] : [])
            ->filter(fn (mixed $id): bool => ModelKey::isInteger($id))
            ->map(fn (int|string $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return Collection<string, IsAuditEvent>
     */
    private static function registered(): Collection
    {
        return ConfigEnumCases::registered('system.audit.events', IsAuditEvent::class);
    }

    private static function modelOf(mixed $type): ?Model
    {
        $class = is_string($type) ? Relation::getMorphedModel($type) : null;

        if ($class === null) {
            return null;
        }

        return new $class;
    }

    /**
     * @return Builder<Model>
     */
    private static function recordQuery(mixed $type): Builder
    {
        /** @var Model $model */
        $model = self::modelOf($type);

        return $model->newQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    private static function subjectModel(Activity $entry): ?Model
    {
        return self::modelOf($entry->subject_type);
    }

    /**
     * @return array<string, string>
     */
    private static function modelEvents(?string $type): array
    {
        $model = self::modelOf($type);

        if (! $model instanceof HasAuditLabels) {
            return [];
        }

        return $model->auditEvents();
    }

    /**
     * @param  array<string, string>  $events
     * @return Collection<int, string>
     */
    private static function eventsMatching(array $events, string $term): Collection
    {
        return collect($events)
            ->filter(fn (string $label): bool => str($label)->lower()->contains($term))
            ->keys();
    }

    private static function recordName(?Model $record): ?string
    {
        if (! $record instanceof Model) {
            return null;
        }

        if (! method_exists($record, 'auditLabel')) {
            return self::attributeLabel($record);
        }

        $label = $record->auditLabel();

        return is_string($label) ? $label : null;
    }

    /**
     * @param  list<mixed>  $ids
     * @return array<array-key, string>|null
     */
    private static function relatedNames(?Model $model, string $field, #[SensitiveParameter] array $ids): ?array
    {
        $relation = self::belongsTo($model, $field);

        if (! $relation instanceof BelongsTo) {
            return null;
        }

        if ($relation instanceof MorphTo) {
            return [];
        }

        $keys = collect($ids)
            ->filter(fn (#[SensitiveParameter] mixed $id): bool => is_int($id) || is_string($id))
            ->values();

        return $relation->getQuery()
            ->whereKey($keys)
            ->get()
            ->mapWithKeys(fn (Model $record): array => self::nameEntry($record))
            ->all();
    }

    /**
     * @return array<array-key, string>
     */
    private static function nameEntry(Model $record): array
    {
        $key = $record->getKey();
        $name = self::recordName($record);

        if (! is_int($key) && ! is_string($key)) {
            return [];
        }

        if ($name === null) {
            return [];
        }

        return [$key => $name];
    }

    /**
     * @return BelongsTo<Model, Model>|null
     */
    private static function belongsTo(?Model $model, string $field): ?BelongsTo
    {
        $method = str($field)->replaceEnd('_id', '')->camel()->value();

        if (! $model instanceof Model || ! str_ends_with($field, '_id') || ! method_exists($model, $method)) {
            return null;
        }

        $type = new ReflectionMethod($model, $method)->getReturnType();

        if (! $type instanceof ReflectionNamedType || ! is_a($type->getName(), BelongsTo::class, true)) {
            return null;
        }

        $relation = Relation::noConstraints(fn (): mixed => $model->{$method}());

        if (! $relation instanceof BelongsTo || $relation->getForeignKeyName() !== $field) {
            return null;
        }

        /** @var BelongsTo<Model, Model> $relation */
        return $relation;
    }

    /**
     * @param  array<array-key, string>|null  $names
     */
    private static function format(?Model $model, string $field, #[SensitiveParameter] mixed $value, ?array $names): string
    {
        if ($value === null) {
            return '';
        }

        $label = self::valueLabel($model, $field, $value)
            ?? self::enumLabel($model, $field, $value)
            ?? self::stateLabel($model, $field, $value);

        if ($label !== null) {
            return $label;
        }

        return match (true) {
            is_bool($value) => (string) __($value ? 'common/audit.yes' : 'common/audit.no'),
            $names !== null && (is_int($value) || is_string($value)) => $names[(string) $value] ?? '#'.$value,
            is_string($value) && self::isDate($model, $field) => (string) Preferences::current()->calendarDate(CarbonImmutable::parse($value)),
            is_string($value) && self::isDateTime($model, $field) => (string) Preferences::current()->datetime(CarbonImmutable::parse($value)),
            is_scalar($value) => (string) $value,
            self::isRowList($value) => self::rowLines($value),
            default => (string) json_encode($value),
        };
    }

    private static function valueLabel(?Model $model, string $field, #[SensitiveParameter] mixed $value): ?string
    {
        if (! $model instanceof HasAuditLabels) {
            return null;
        }

        return $model->auditValueLabel($field, $value);
    }

    private static function enumLabel(?Model $model, string $field, #[SensitiveParameter] mixed $value): ?string
    {
        $cast = self::castOf($model, $field);

        if ($cast === null || ! is_a($cast, BackedEnum::class, true) || (! is_int($value) && ! is_string($value))) {
            return null;
        }

        $case = collect($cast::cases())->first(fn (BackedEnum $case): bool => (string) $case->value === (string) $value);

        if (! $case instanceof BackedEnum || ! method_exists($case, 'label')) {
            return null;
        }

        $label = $case->label();

        if (! $label instanceof Htmlable && ! is_string($label)) {
            return null;
        }

        return self::plainLabel($label);
    }

    private static function stateLabel(?Model $model, string $field, #[SensitiveParameter] mixed $value): ?string
    {
        $cast = self::castOf($model, $field);

        if ($cast === null || ! is_subclass_of($cast, State::class) || ! is_string($value)) {
            return null;
        }

        $label = $cast::options()->get($value);

        if ($label === null) {
            return null;
        }

        return self::plainLabel($label);
    }

    private static function castOf(?Model $model, string $field): ?string
    {
        $cast = $model?->getCasts()[$field] ?? null;

        return is_string($cast) ? $cast : null;
    }

    private static function plainLabel(Htmlable|string $label): string
    {
        return $label instanceof Htmlable ? html_entity_decode(strip_tags($label->toHtml()), ENT_QUOTES | ENT_HTML5) : $label;
    }

    /**
     * @phpstan-assert-if-true non-empty-list<array<array-key, scalar|null>> $value
     */
    private static function isRowList(#[SensitiveParameter] mixed $value): bool
    {
        if (! is_array($value) || $value === [] || ! array_is_list($value)) {
            return false;
        }

        return collect($value)->every(fn (#[SensitiveParameter] mixed $row): bool => is_array($row)
            && $row !== []
            && ! array_is_list($row)
            && collect($row)->first() !== null
            && collect($row)->every(fn (#[SensitiveParameter] mixed $item): bool => $item === null || is_scalar($item)));
    }

    /**
     * @param  list<array<array-key, scalar|null>>  $rows
     */
    private static function rowLines(#[SensitiveParameter] array $rows): string
    {
        return collect($rows)
            ->map(function (#[SensitiveParameter] array $row): string {
                $values = collect($row)
                    ->reject(fn (#[SensitiveParameter] mixed $value): bool => $value === null || $value === '')
                    ->map(fn (#[SensitiveParameter] mixed $value): string => match ($value) {
                        true => (string) __('common/audit.yes'),
                        false => (string) __('common/audit.no'),
                        default => (string) $value,
                    })
                    ->values();
                $details = $values->slice(1);

                if ($details->isEmpty()) {
                    return (string) $values->first();
                }

                return "{$values->first()} ({$details->implode(', ')})";
            })
            ->implode("\n");
    }

    private static function isDate(?Model $model, string $field): bool
    {
        return (bool) $model?->hasCast($field, self::DATE_CASTS);
    }

    private static function isDateTime(?Model $model, string $field): bool
    {
        if (! $model instanceof Model) {
            return false;
        }

        return $model->hasCast($field, self::DATETIME_CASTS) || collect($model->getDates())->containsStrict($field);
    }
}

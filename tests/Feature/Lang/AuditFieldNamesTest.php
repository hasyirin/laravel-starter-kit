<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Concerns\Models\InteractsWithAuditLog;
use App\Domain\Shared\Common\Contracts\Models\HasAuditLabels;
use App\Domain\User\Support\Languages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * @return Collection<int, string>
 */
function auditLanguages(): Collection
{
    $languages = Languages::all()->keys();

    expect($languages)->not->toBeEmpty('No language found in Languages::all().');

    return $languages;
}

/**
 * @return Collection<string, Model>
 */
function auditedModels(): Collection
{
    $models = collect(Relation::morphMap())
        ->filter(fn (string $class): bool => str_starts_with($class, 'App\\'))
        ->filter(fn (string $class): bool => in_array(InteractsWithAuditLog::class, class_uses_recursive($class), true))
        ->map(fn (string $class): Model => new $class)
        ->filter(fn (Model $model): bool => new ReflectionMethod($model, 'shouldLogEvent')->invoke($model, 'deleted') === true);

    expect($models)->not->toBeEmpty('No audited model found in the morph map.');

    return $models;
}

/**
 * @return Collection<int, string>
 */
function auditedFields(Model $model): Collection
{
    return collect(Schema::getColumnListing($model->getTable()))
        ->diff($model->getActivitylogOptions()->logExceptAttributes)
        ->values();
}

function auditFieldHasName(Model $model, string $field, string $language): bool
{
    if (trans()->hasForLocale("common/inputs.$field", $language) || trans()->hasForLocale("validation.attributes.$field", $language)) {
        return true;
    }

    if (! $model instanceof HasAuditLabels) {
        return false;
    }

    $locale = app()->getLocale();
    app()->setLocale($language);

    try {
        return $model->auditFieldLabel($field) !== null;
    } finally {
        app()->setLocale($locale);
    }
}

function auditLabelledModel(string $namedIn): Model&HasAuditLabels
{
    $model = new class extends Model implements HasAuditLabels
    {
        public string $namedIn = '';

        public function auditEvents(): array
        {
            return [];
        }

        public function auditFieldLabel(string $field): ?string
        {
            return match ($field) {
                'dossier_reference' => 'Reference',
                'one_language_code' => app()->getLocale() === $this->namedIn ? 'Code' : null,
                'broken_column' => throw new RuntimeException('The label failed.'),
                default => null,
            };
        }

        public function auditValueLabel(string $field, #[SensitiveParameter] mixed $value): ?string
        {
            return null;
        }
    };
    $model->namedIn = $namedIn;

    return $model;
}

test('each field that the audit log records has a name in each language', function (): void {
    $models = auditedModels();

    $models->each(function (Model $model, string $alias): void {
        $columns = Schema::getColumnListing($model->getTable());

        expect($columns)->not->toBeEmpty("The model `$alias` has no columns. Check its table name.");
    });

    auditLanguages()->each(function (string $language) use ($models): void {
        $missing = $models
            ->flatMap(fn (Model $model, string $alias): Collection => auditedFields($model)
                ->reject(fn (string $field): bool => auditFieldHasName($model, $field, $language))
                ->map(fn (string $field): string => "$alias.$field"))
            ->values();

        expect($missing->all())->toBe([], "Fields without a name in `$language`. Add a name to `attributes` in `validation.php` of that language, name it with `auditFieldLabel()` of the model, or leave the column out of the log with `auditExcludedColumns()` on the model.");
    });
});

test('each model that the audit log records has a name in each language', function (): void {
    $models = auditedModels();

    auditLanguages()->each(function (string $language) use ($models): void {
        $missing = $models
            ->keys()
            ->reject(fn (string $alias): bool => trans()->hasForLocale("common/audit.subjects.$alias", $language))
            ->values();

        expect($missing->all())->toBe([], "Models without a name in `$language`. Add a name to `subjects` in `common/audit.php` of that language.");
    });
});

test('a field that its model names has a name in each language that the model names it in', function (): void {
    $languages = auditLanguages();
    $model = auditLabelledModel($languages->last());
    app()->setLocale($languages->first());

    $languages->each(function (string $language) use ($model, $languages): void {
        expect(auditFieldHasName($model, 'dossier_reference', $language))->toBeTrue()
            ->and(auditFieldHasName($model, 'unnamed_column', $language))->toBeFalse()
            ->and(auditFieldHasName($model, 'one_language_code', $language))->toBe($language === $languages->last())
            ->and(app()->getLocale())->toBe($languages->first());
    });
});

test('the check of a field name restores the language when the model fails', function (): void {
    $languages = auditLanguages();
    app()->setLocale($languages->first());

    expect(fn (): bool => auditFieldHasName(auditLabelledModel($languages->first()), 'broken_column', $languages->last()))->toThrow(RuntimeException::class)
        ->and(app()->getLocale())->toBe($languages->first());
});

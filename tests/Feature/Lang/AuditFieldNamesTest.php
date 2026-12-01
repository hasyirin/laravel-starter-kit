<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Concerns\Models\InteractsWithAuditLog;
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

function auditFieldHasName(string $field, string $language): bool
{
    if (trans()->hasForLocale("common/inputs.$field", $language)) {
        return true;
    }

    return trans()->hasForLocale("validation.attributes.$field", $language);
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
                ->reject(fn (string $field): bool => auditFieldHasName($field, $language))
                ->map(fn (string $field): string => "$alias.$field"))
            ->values();

        expect($missing->all())->toBe([], "Fields without a name in `$language`. Add a name to `attributes` in `validation.php` of that language, or leave the column out of the log with `auditExcludedColumns()` on the model.");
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

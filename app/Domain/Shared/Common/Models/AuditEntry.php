<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Models;

use App\Domain\Shared\Common\Concerns\Models\InteractsWithMedia;
use App\Domain\Shared\Common\Contracts\Models\HasMedia;
use App\Domain\Shared\Common\Relations\MappedMorphTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Activity;

class AuditEntry extends Activity implements HasMedia
{
    use InteractsWithMedia;

    /**
     * @param  string  $target
     * @param  string  $name
     * @param  string  $type
     * @param  string  $id
     * @param  string|null  $ownerKey
     * @return MorphTo<Model, $this>
     */
    protected function morphInstanceTo($target, $name, $type, $id, $ownerKey): MorphTo
    {
        if (! MappedMorphTo::isUnmapped($target)) {
            return parent::morphInstanceTo($target, $name, $type, $id, $ownerKey);
        }

        // The type has no model, so a query of the relation reads this table. whereKey([]) makes it find no row.
        return $this->morphEagerTo($name, $type, $id, $ownerKey ?? $this->getKeyName())->whereKey([]);
    }

    /**
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  TDeclaringModel  $parent
     * @param  string  $foreignKey
     * @param  string|null  $ownerKey
     * @param  string  $type
     * @param  string  $relation
     * @return MappedMorphTo<TRelatedModel, TDeclaringModel>
     */
    protected function newMorphTo(Builder $query, Model $parent, $foreignKey, $ownerKey, $type, $relation): MappedMorphTo
    {
        return new MappedMorphTo($query, $parent, $foreignKey, $ownerKey, $type, $relation);
    }
}

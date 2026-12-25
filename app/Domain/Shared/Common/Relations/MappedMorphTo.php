<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Relations;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends MorphTo<TRelatedModel, TDeclaringModel>
 */
class MappedMorphTo extends MorphTo
{
    public static function isUnmapped(mixed $type): bool
    {
        return is_string($type)
            && $type !== ''
            && Relation::requiresMorphMap()
            && Relation::getMorphedModel($type) === null;
    }

    /**
     * @return TRelatedModel|null
     */
    public function getResults(): ?Model
    {
        if (self::isUnmapped($this->child->getAttribute($this->morphType))) {
            return null;
        }

        return parent::getResults();
    }

    /**
     * @param  string  $type
     * @return Collection<int, TRelatedModel>
     */
    protected function getResultsByType($type): Collection
    {
        if (self::isUnmapped($type)) {
            return $this->related->newCollection();
        }

        return parent::getResultsByType($type);
    }
}

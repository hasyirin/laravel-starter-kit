<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Locked;

trait LoadsMore
{
    private const int LOAD_STEP = 10;

    #[Locked]
    public int $loadLimit = self::LOAD_STEP;

    public function loadMore(): void
    {
        $this->loadLimit += self::LOAD_STEP;
    }

    public function updatedLoadsMore(string $property): void
    {
        $filtered = collect($this->filterProperties())
            ->contains(fn (string $filter): bool => $property === $filter || str_starts_with($property, $filter.'.'));

        if ($filtered) {
            $this->resetLoaded();
        }
    }

    /**
     * @return list<string>
     */
    protected function filterProperties(): array
    {
        return [];
    }

    protected function resetLoaded(): void
    {
        $this->loadLimit = self::LOAD_STEP;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>|Relation<TModel, *, *>  $query
     * @return Paginator<int, TModel>
     */
    protected function loaded(Builder|Relation $query): Paginator
    {
        // @phpstan-ignore return.type (Relation loses TModel through its Builder mixin)
        return $query->simplePaginate($this->loadLimit, page: 1);
    }
}

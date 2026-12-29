<?php

declare(strict_types=1);

namespace App\Domain\Shared\Common\Transitions;

use App\Domain\Shared\Common\Exceptions\StaleState;
use App\Domain\Shared\Common\Exceptions\StateNotSaved;
use App\Domain\Shared\Common\Support\ModelSnapshot;
use Illuminate\Database\Eloquent\Model;
use Spatie\ModelStates\DefaultTransition;

/**
 * @template TModel of Model
 */
class Transition extends DefaultTransition
{
    /**
     * @var TModel
     */
    protected $model;

    private bool $checked = false;

    private ?string $blockedReason = null;

    public static function ability(): string
    {
        return str(class_basename(static::class))->kebab()->value();
    }

    public function reason(): ?string
    {
        return null;
    }

    public function canTransition(): bool
    {
        if (! $this->checked) {
            $this->blockedReason = $this->reason();
            $this->checked = true;
        }

        return $this->blockedReason === null;
    }

    public function blockedReason(): ?string
    {
        return $this->blockedReason;
    }

    /**
     * @return TModel
     */
    public function handle(): Model
    {
        return $this->model->getConnection()->transaction(function (): Model {
            ModelSnapshot::restoreOnRollBack($this->model);

            $this->lock();

            if ($this->model->exists) {
                $current = $this->model->newQueryWithoutScopes()->lockForUpdate()->whereKey($this->model->getKey())->first();

                if ($current === null || $current->getRawOriginal($this->field) !== $this->model->getRawOriginal($this->field) || $this->trashedSinceLoad($current)) {
                    throw StaleState::make($this->model, $this->field);
                }
            }

            $this->model->setAttribute($this->field, $this->newState);
            $this->apply();

            if (! $this->model->save()) {
                throw StateNotSaved::make($this->model, $this->field);
            }

            return $this->model;
        });
    }

    /**
     * Lock the rows that come before the record in the lock order, such as a parent row.
     */
    protected function lock(): void {}

    protected function apply(): void {}

    private function trashedSinceLoad(Model $current): bool
    {
        if (! method_exists($this->model, 'getDeletedAtColumn')) {
            return false;
        }

        $column = $this->model->getDeletedAtColumn();

        if (! is_string($column)) {
            return false;
        }

        return $this->model->getRawOriginal($column) === null && $current->getRawOriginal($column) !== null;
    }
}

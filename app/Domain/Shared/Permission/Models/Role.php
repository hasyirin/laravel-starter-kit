<?php

declare(strict_types=1);

namespace App\Domain\Shared\Permission\Models;

use App\Domain\Shared\Common\Concerns\Models\InteractsWithAuditLog;
use App\Domain\Shared\Common\Concerns\Models\InteractsWithTimestamps;
use App\Domain\Shared\Common\Concerns\Models\RejectsMalformedRouteKey;
use App\Domain\Shared\Permission\Observers\RoleObserver;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use LogicException;

/**
 * @property string $name
 * @property string $guard_name
 * @property bool $is_system
 * @property CarbonImmutable|null $deleted_at
 */
#[ObservedBy(RoleObserver::class)]
class Role extends \Spatie\Permission\Models\Role
{
    use InteractsWithAuditLog;
    use InteractsWithTimestamps;
    use RejectsMalformedRouteKey;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'guard_name',
    ];

    protected $attributes = [
        'is_system' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            ...parent::casts(),
        ];
    }

    public function delete(): ?bool
    {
        throw_if($this->is_system, LogicException::class, 'System roles cannot be deleted.');
        throw_if($this->heldByUsers(), LogicException::class, 'Roles that users hold cannot be deleted.');
        throw_if($this->isForceDeleting() && $this->assignedToProfiles(), LogicException::class, 'Roles assigned to profiles cannot be deleted.');

        return parent::delete();
    }

    public function restore(): never
    {
        throw new LogicException('Deleted roles cannot be restored.');
    }

    /**
     * @param  Model|int|string|array<int, Model|int|string>|Collection<int, Model|int|string>  $models
     */
    public function syncModels(array|Collection|Model|int|string $models, ?string $modelClass = null): static
    {
        throw_if($this->assignedToProfiles(), LogicException::class, 'The roles of a profile cannot be changed.');

        return $this->getConnection()->transaction(fn (): static => parent::syncModels($models, $modelClass));
    }

    /**
     * @return MorphToMany<Model, $this>
     */
    protected function relationForModel(string $modelClass): MorphToMany
    {
        throw_if(is_a($modelClass, Profile::class, true), LogicException::class, 'The roles of a profile cannot be changed.');

        return parent::relationForModel($modelClass);
    }

    public function assignedToProfiles(): bool
    {
        return parent::relationForModel(Profile::class)->exists();
    }

    public function heldByUsers(): bool
    {
        if ($this->trashed()) {
            return false;
        }

        if (parent::relationForModel(User::class)->exists()) {
            return true;
        }

        $user = new User;
        $profile = new Profile;

        return parent::relationForModel(Profile::class)
            ->whereExists($user->newQuery()->whereColumn($user->getQualifiedKeyName(), $profile->qualifyColumn('user_id')))
            ->whereNotExists(fn (QueryBuilder $successors): QueryBuilder => $successors
                ->from($profile->getTable(), 'successors')
                ->whereColumn('successors.user_id', $profile->qualifyColumn('user_id'))
                ->whereColumn("successors.{$profile->getKeyName()}", '>', $profile->getQualifiedKeyName())
                ->whereNull("successors.{$profile->getDeletedAtColumn()}"))
            ->exists();
    }

    /**
     * @return list<string>
     */
    protected function auditExcludedColumns(): array
    {
        return ['guard_name'];
    }

    /**
     * @return Attribute<string, never>
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn (): string => $this->is_system ? (string) __("user/roles.$this->name") : $this->name);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Shared\Documentation\Support;

use App\Domain\Shared\Common\Contracts\Policies\HasStepAccess;
use App\Domain\Shared\Common\Enums\StepAccessKind;
use App\Domain\Shared\Common\Policies\Policy;
use App\Domain\Shared\Common\States\State;
use App\Domain\Shared\Common\Support\StepAccess;
use App\Domain\Shared\Permission\Models\Role;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class StateGraph
{
    public const string ANY = 'any_state';

    /**
     * @var Collection<int, Role>|null
     */
    private ?Collection $roles = null;

    /**
     * @var array<string, list<StepAccess>>|null
     */
    private ?array $access = null;

    /**
     * @param  class-string<Model>  $model
     * @param  class-string<State<Model>>  $state
     */
    private function __construct(private readonly string $model, private readonly string $state, private readonly ?string $language = null) {}

    /**
     * @param  array<string, string>  $options
     */
    public static function fromOptions(array $options): self
    {
        $model = $options['model'] ?? '';
        $field = $options['field'] ?? '';
        $state = is_subclass_of($model, Model::class) ? new $model()->getCasts()[$field] ?? null : null;

        if (is_string($state) && is_subclass_of($state, State::class)) {
            return new self($model, $state, $options[DocsLanguages::ATTRIBUTE] ?? null);
        }

        throw new InvalidArgumentException("A state section needs a model and its state field, but [{$model}] and [{$field}] are not.");
    }

    public static function quote(string $text): string
    {
        return str_replace('"', '#quot;', $text);
    }

    /**
     * @return array<string, string>
     */
    public function states(): array
    {
        return $this->state::options()
            ->map(fn (Htmlable|string $label): string => $label instanceof Htmlable ? $label->toHtml() : $label)
            ->all();
    }

    /**
     * @return list<array{from: string, to: string, step: string}>
     */
    public function transitions(): array
    {
        return array_values(collect($this->state::config()->allowedTransitions)
            ->keys()
            ->map(fn (string $key): array => [
                'from' => str($key)->before('->')->value(),
                'to' => str($key)->after('->')->value(),
                'step' => $this->state::abilityTo(str($key)->before('->')->value(), str($key)->after('->')->value()),
            ])
            ->all());
    }

    /**
     * @return list<array{from: string|null, to: string, step: string}>
     */
    public function steps(): array
    {
        $transitions = $this->transitions();
        $others = count($this->states()) - 1;

        $open = collect($transitions)
            ->groupBy('to')
            ->map(function (SupportCollection $into, string $to) use ($others): bool {
                $sources = $into->pluck('from')
                    ->reject(fn (string $from): bool => $from === $to)
                    ->uniqueStrict();

                return $others >= 3 && $sources->count() === $others && $into->pluck('step')->uniqueStrict()->count() === 1;
            });

        $steps = [];

        foreach ($transitions as $transition) {
            $collapsed = ['from' => null, 'to' => $transition['to'], 'step' => $transition['step']];

            if (! $open[$transition['to']]) {
                $steps[] = $transition;
            } elseif (! in_array($collapsed, $steps, true)) {
                $steps[] = $collapsed;
            }
        }

        return $steps;
    }

    public function stepLabel(string $step): ?string
    {
        $key = "common/workflows.steps.{$step}";

        if ($this->language === null || ! trans()->hasForLocale($key, $this->language)) {
            return null;
        }

        $label = trans()->get($key, [], $this->language);

        return is_string($label) ? $label : null;
    }

    public function default(): ?string
    {
        $default = $this->state::config()->defaultStateClass;

        return $default === null ? null : $default::getMorphClass();
    }

    public function policy(): ?Policy
    {
        $policy = Gate::getPolicyFor($this->model);

        if (! $policy instanceof Policy) {
            return null;
        }

        return $policy;
    }

    public function permission(string $step): ?string
    {
        $policy = $this->policy();
        $permission = $policy instanceof Policy ? config($policy->path($step)) : null;

        return is_string($permission) ? $permission : null;
    }

    /**
     * @return list<StepAccess>
     */
    public function access(string $step): array
    {
        $this->access ??= $this->declaredAccess();

        return $this->access[$step] ?? [];
    }

    /**
     * @return list<array{key: string, label: string, holder: bool}>
     */
    public function actors(string $step): array
    {
        $access = collect($this->access($step));

        if ($access->isEmpty()) {
            return array_values(collect($this->ownRoles($step))
                ->map(fn (array $role): array => [...$role, 'holder' => false])
                ->all());
        }

        $plain = $access
            ->where('kind', StepAccessKind::Permission)
            ->flatMap(fn (StepAccess $entry): array => $this->entryRoles($entry))
            ->pluck('key');

        $roles = $access
            ->flatMap(fn (StepAccess $entry): array => $this->entryRoles($entry))
            ->unique('key')
            ->map(fn (array $role): array => [...$role, 'holder' => $plain->doesntContain($role['key'])])
            ->values()
            ->all();

        return [
            ...($access->contains('kind', StepAccessKind::Owner) ? [['key' => 'owner', 'label' => (string) __('docs.sections.record_owner'), 'holder' => false]] : []),
            ...$roles,
            ...($access->contains('kind', StepAccessKind::System) ? [['key' => 'system', 'label' => (string) __('docs.sections.system'), 'holder' => false]] : []),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public function roles(string $permission): array
    {
        return $this->allRoles()
            ->reject(fn (Role $role): bool => $this->bypasses($role))
            ->filter(fn (Role $role): bool => $role->permissions->contains('name', $permission))
            ->map(fn (Role $role): array => ['key' => "role:{$role->id}", 'label' => $role->label])
            ->values()
            ->all();
    }

    public function bypassNote(): ?string
    {
        $bypass = config()->string('system.permissions.bypass-authorization');

        if ($this->allRoles()->doesntContain(fn (Role $role): bool => $this->bypasses($role))) {
            return null;
        }

        return (string) __('docs.sections.bypass', ['permission' => $bypass]);
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function ownRoles(string $step): array
    {
        $permission = $this->permission($step);

        if ($permission === null) {
            return [];
        }

        return array_values($this->roles($permission));
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    private function entryRoles(StepAccess $entry): array
    {
        $permission = $entry->ability === null ? null : $this->permission($entry->ability);

        if ($permission === null) {
            return [];
        }

        return $this->roles($permission);
    }

    /**
     * @return array<string, list<StepAccess>>
     */
    private function declaredAccess(): array
    {
        $policy = $this->policy();

        if (! $policy instanceof HasStepAccess) {
            return [];
        }

        $steps = $this->modelSteps();

        return collect($policy->stepAccess())
            ->map(function (StepAccess|array $access, string $step) use ($policy, $steps): array {
                $entries = $access instanceof StepAccess ? [$access] : $access;

                if ($steps->doesntContain($step)) {
                    throw new InvalidArgumentException('The step access of ['.$policy::class."] needs steps of [{$this->model}], but [{$step}] is not one.");
                }

                throw_if($entries === [], InvalidArgumentException::class, 'The step access of ['.$policy::class."] needs an entry for each step, but [{$step}] has none.");

                foreach ($entries as $entry) {
                    if ($entry->ability !== null && $this->permission($entry->ability) === null) {
                        throw new InvalidArgumentException('The step access of ['.$policy::class."] needs a permission for each ability, but [{$entry->ability}] of [{$step}] has none at [{$policy->path($entry->ability)}].");
                    }
                }

                return $entries;
            })
            ->all();
    }

    /**
     * @return SupportCollection<int, string>
     */
    private function modelSteps(): SupportCollection
    {
        return collect(new $this->model()->getCasts())
            ->filter(fn (string $cast): bool => is_subclass_of($cast, State::class))
            ->flatMap(fn (string $state): array => collect(new self($this->model, $state, $this->language)->transitions())
                ->map(fn (array $transition): string => $transition['step'])
                ->all())
            ->values();
    }

    private function bypasses(Role $role): bool
    {
        return $role->checkPermissionTo(config()->string('system.permissions.bypass-authorization'));
    }

    /**
     * @return Collection<int, Role>
     */
    private function allRoles(): Collection
    {
        return $this->roles ??= Role::query()->with('permissions')->orderBy('name')->get();
    }
}

<?php

declare(strict_types=1);

namespace App\Livewire\Components\Navigation;

use App\Domain\User\Models\User;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

final class Item
{
    private const array COLORS = ['red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose'];

    /**
     * @var Collection<int, Item>
     */
    public Collection $children;

    public bool $accessible;

    public bool $disabled;

    public readonly string|int|null $badge;

    public readonly ?string $badgeColor;

    public readonly ?string $iconColor;

    public readonly ?string $tooltip;

    /**
     * @param  array<string, mixed>  $parameters
     * @param  (Closure(): bool)|array{0: string, 1?: mixed}|string|bool  $accessible
     * @param  Arrayable<array-key, Item>|array<array-key, Item>  $children
     * @param  (Closure(): bool)|bool  $disabled
     */
    public function __construct(
        public readonly string $label,
        public readonly ?string $icon = null,
        public readonly ?string $route = null,
        public readonly array $parameters = [],
        public readonly ?string $active = null,
        public readonly ?string $href = null,
        Closure|array|string|bool $accessible = true,
        string|int|null $badge = null,
        Arrayable|array $children = [],
        Closure|bool $disabled = false,
        ?string $badgeColor = null,
        ?string $iconColor = null,
        ?string $tooltip = null,
    ) {
        $allChildren = collect($children)->ensure(self::class);
        $this->children = $allChildren->filter(fn (self $child): bool => $child->accessible)->values();

        /** @var User|null $user */
        $user = auth()->user();

        $this->accessible = match (true) {
            $allChildren->isNotEmpty() && $this->children->isEmpty() => false,
            is_array($accessible) => $user?->can(...$accessible) ?? false,
            is_string($accessible) => $user?->can($accessible) ?? false,
            $accessible instanceof Closure => ($accessible)(),
            default => $accessible,
        };

        $this->disabled = match (true) {
            ! $this->accessible => false,
            $this->children->isNotEmpty() && $this->children->every(fn (self $child): bool => $child->disabled) => true,
            $disabled instanceof Closure => ($disabled)(),
            default => $disabled,
        };

        $this->badge = empty($badge) ? null : $badge;
        $this->badgeColor = in_array($badgeColor, self::COLORS, true) ? $badgeColor : null;
        $this->iconColor = in_array($iconColor, self::COLORS, true) ? $iconColor : null;
        $this->tooltip = blank($tooltip) ? null : $tooltip;
    }

    public function active(): bool
    {
        if ($this->disabled) {
            return false;
        }

        if ($this->children->isNotEmpty()) {
            return $this->children->contains(fn (self $child): bool => $child->active());
        }

        return request()->routeIs($this->active ?? $this->route)
            && collect($this->parameters)->every(fn (mixed $value, string $key): bool => request()->route($key) === $value);
    }

    public function total(): ?int
    {
        $total = $this->contributions()->sum(fn (array $contribution): int => $contribution['number']);

        if ($total === 0) {
            return null;
        }

        return $total;
    }

    public function totalColor(): ?string
    {
        $colors = $this->contributions()
            ->map(fn (array $contribution): ?string => $contribution['color'])
            ->unique();

        if ($colors->count() !== 1) {
            return null;
        }

        return $colors->first();
    }

    public function shownBadge(): string|int|null
    {
        return $this->badge ?? $this->total();
    }

    public function shownBadgeColor(): ?string
    {
        if ($this->badge !== null) {
            return $this->badgeColor;
        }

        return $this->totalColor();
    }

    public function fluxIcon(string $variant, string $class): View|string|null
    {
        if ($this->icon === null || $this->iconColor === null) {
            return $this->icon;
        }

        return view('partials.navigation.icon', ['icon' => $this->icon, 'color' => $this->iconColor, 'variant' => $variant, 'class' => $class]);
    }

    public function href(): ?string
    {
        return $this->route ? route($this->route, $this->parameters) : $this->href;
    }

    public function hasRoute(): bool
    {
        return filled($this->route);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @param  (Closure(): bool)|array{0: string, 1?: mixed}|string|bool  $accessible
     * @param  Arrayable<array-key, Item>|array<array-key, Item>  $children
     * @param  (Closure(): bool)|bool  $disabled
     */
    public static function make(
        string $label,
        ?string $icon = null,
        ?string $route = null,
        array $parameters = [],
        ?string $active = null,
        ?string $href = null,
        Closure|array|string|bool $accessible = true,
        string|int|null $badge = null,
        Arrayable|array $children = [],
        Closure|bool $disabled = false,
        ?string $badgeColor = null,
        ?string $iconColor = null,
        ?string $tooltip = null,
    ): self {
        return new self($label, $icon, $route, $parameters, $active, $href, $accessible, $badge, $children, $disabled, $badgeColor, $iconColor, $tooltip);
    }

    /**
     * @return Collection<int, array{number: int, color: ?string}>
     */
    private function contributions(): Collection
    {
        return $this->children
            ->map(fn (self $child): ?array => $child->contribution())
            ->filter()
            ->values();
    }

    /**
     * @return array{number: int, color: ?string}|null
     */
    private function contribution(): ?array
    {
        if ($this->badge !== null && ! $this->countable()) {
            return null;
        }

        if ($this->badge !== null) {
            return ['number' => (int) $this->badge, 'color' => $this->badgeColor];
        }

        $total = $this->total();

        if ($total === null) {
            return null;
        }

        return ['number' => $total, 'color' => $this->totalColor()];
    }

    private function countable(): bool
    {
        $badge = (string) $this->badge;

        return ctype_digit($badge) && strlen($badge) < 10 && (int) $badge > 0;
    }

    public function render(Style $style): View
    {
        return view("partials.navigation.{$style->value}.item", ['item' => $this, 'style' => $style]);
    }
}

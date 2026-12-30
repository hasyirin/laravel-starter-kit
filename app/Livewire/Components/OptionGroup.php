<?php

declare(strict_types=1);

namespace App\Livewire\Components;

use BackedEnum;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

final readonly class OptionGroup
{
    /**
     * @param  Collection<array-key, Option|BackedEnum|Htmlable|string|int|float|null>  $options
     */
    private function __construct(private string $label, private Collection $options) {}

    /**
     * @param  iterable<array-key, Option|BackedEnum|Htmlable|string|int|float|null>  $options
     */
    public static function make(string $label, iterable $options): self
    {
        return new self($label, collect($options));
    }

    public function label(): string
    {
        return $this->label;
    }

    /**
     * @return Collection<int, Option>
     */
    public function options(): Collection
    {
        return Option::collect($this->options);
    }
}

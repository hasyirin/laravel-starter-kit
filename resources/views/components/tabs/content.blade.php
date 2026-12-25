@props([
    'panels',
    'currentTab' => null,
    'orientation' => 'horizontal',
    'params' => [],
])

@php
    $keptAliveValues = collect($panels)
        ->filter(fn (App\Livewire\Components\Tab $tab): bool => $tab->keptAlive())
        ->map(fn (App\Livewire\Components\Tab $tab): string => Js::from($tab->slug())->toHtml());
    $defaultSlug = collect($panels)->first(fn (App\Livewire\Components\Tab $tab): bool => $tab->default())?->slug() ?? '';
    $shownSlug = "(\$wire.tab || (\$wire.\$get('defaultTabSlug') ?? ".Js::from($defaultSlug)->toHtml().'))';
@endphp

<div {{ $attributes->class('transition-opacity data-tabs-pending:opacity-50') }} data-tab-content wire:ignore.self>
    @foreach($panels as $tab)
        @php
            $slug = $tab->slug();
            $content = $tab->resolvedContent();
            $mergedParams = array_merge($tab->resolvedParams(), $params);
            $showWhen = match (true) {
                $tab->keptAlive() => $shownSlug.' === '.Js::from($slug),
                $keptAliveValues->isNotEmpty() => '! ['.$keptAliveValues->implode(', ').'].includes('.$shownSlug.')',
                default => null,
            };
        @endphp

        <div
            wire:key="tab-content-{{ $slug }}"
            data-tab-panel="{{ $slug }}"
            class="animate-tab-enter motion-reduce:animate-none"
            @if($showWhen !== null) x-show="{{ $showWhen }}" @endif
            @if($slug !== $currentTab?->slug()) style="display: none" @endif
        >
            @if($content instanceof Illuminate\Contracts\View\View)
                {{ $content->with($mergedParams) }}
            @else
                @livewire($content, $tab->isLazy() ? [...$mergedParams, 'lazy' => true] : $mergedParams, key('tab-content-'.$slug))
            @endif
        </div>
    @endforeach
</div>

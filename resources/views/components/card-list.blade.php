@props([
    'hasMore' => false,
    'loadMore' => 'loadMore',
    'label' => null,
    'detailsWidth' => '16rem',
    'actionsWidth' => '10rem',
])

@php
    if ($attributes->get('x-data') !== null) {
        throw new \InvalidArgumentException('A card list has its own x-data. Put your Alpine state on an element around the list.');
    }

    $hasItems = $slot->hasActualContent();
    $hasFilters = isset($filters);
    $segment = 'flex flex-1 items-center justify-center rounded-md px-3 hover:text-zinc-800 dark:hover:text-white';
@endphp

<div
    {{ $attributes->class('flex flex-col gap-6')->merge(['style' => "--card-list-details: {$detailsWidth}; --card-list-actions: {$actionsWidth}"]) }}
    data-card-list
    x-data="cardList"
    x-bind:data-view="choice"
>
    @if($hasFilters || $hasItems)
        <div class="flex flex-wrap items-start gap-2">
            @if($hasFilters)
                <div {{ $filters->attributes->class('flex min-w-0 flex-1 flex-wrap items-center gap-2') }}>{{ $filters }}</div>
            @endif

            @if($hasItems)
                <div role="group" aria-label="{{ __('common/lists.view') }}" class="ms-auto flex h-10 rounded-lg bg-zinc-800/5 p-1 dark:bg-white/10">
                    <button
                        type="button"
                        aria-label="{{ __('common/lists.grid') }}"
                        x-bind:aria-pressed="pressed('grid')"
                        x-on:click="choose('grid')"
                        @class([$segment, 'bg-white text-zinc-800 shadow-xs dark:bg-white/20 dark:text-white', 'card-rows:bg-transparent card-rows:text-zinc-500 card-rows:shadow-none dark:card-rows:text-zinc-400'])
                    >
                        <flux:icon.squares-2x2 variant="mini" />
                    </button>

                    <button
                        type="button"
                        aria-label="{{ __('common/lists.rows') }}"
                        x-bind:aria-pressed="pressed('rows')"
                        x-on:click="choose('rows')"
                        @class([$segment, 'text-zinc-500 dark:text-zinc-400', 'card-rows:bg-white card-rows:text-zinc-800 card-rows:shadow-xs dark:card-rows:bg-white/20 dark:card-rows:text-white'])
                    >
                        <flux:icon.queue-list variant="mini" />
                    </button>
                </div>
            @endif
        </div>
    @endif

    @if($hasItems)
        <ul
            role="list"
            @if($label !== null) aria-label="{{ $label }}" @endif
            class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 card-rows:grid-cols-1 card-rows:gap-0 card-rows:rounded-xl card-rows:border card-rows:border-zinc-900/10 card-rows:bg-white card-rows:bg-clip-padding card-rows:shadow-xs dark:card-rows:border-white/10 dark:card-rows:bg-white/10 dark:card-rows:bg-clip-border dark:card-rows:shadow-none"
            data-card-list-items
        >
            {{ $slot }}
        </ul>
    @else
        <div
            class="rounded-xl border border-dashed border-zinc-900/15 p-6 text-center text-sm text-zinc-500 dark:border-white/15 dark:text-zinc-400"
            data-card-list-empty
        >
            {{ $empty ?? __('common/records.none') }}
        </div>
    @endif

    @if($hasItems && $hasMore)
        <div class="flex justify-center" data-card-list-more>
            <flux:button wire:click="{{ $loadMore }}" x-on:click="expectMore">{{ __('common/lists.more') }}</flux:button>
        </div>
    @endif

    <div role="status" class="sr-only" data-card-list-status data-loaded="{{ __('common/lists.loaded') }}" wire:ignore></div>
</div>

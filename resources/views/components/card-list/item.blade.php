<li
    {{ $attributes->class('flex flex-col gap-4 rounded-xl border border-zinc-900/10 bg-white bg-clip-padding p-6 shadow-xs focus-visible:outline-offset-2 dark:border-white/10 dark:bg-white/10 dark:bg-clip-border dark:shadow-none card-rows:flex-row card-rows:flex-wrap card-rows:items-center card-rows:gap-x-4 card-rows:gap-y-2 card-rows:rounded-none card-rows:border-x-0 card-rows:border-t-0 card-rows:bg-transparent card-rows:px-4 card-rows:py-3 card-rows:shadow-none card-rows:last:border-b-0 card-rows:focus-visible:-outline-offset-2 card-rows:md:flex-nowrap card-rows:md:gap-6 card-rows:md:px-6') }}
    tabindex="-1"
>
    <div class="flex min-w-0 items-start gap-3 card-rows:basis-full card-rows:md:flex-1" data-card-list-header>
        @isset($checkbox)
            <div class="flex h-5 shrink-0 items-center" data-card-list-checkbox>{{ $checkbox }}</div>
        @endisset

        <div class="flex min-w-0 flex-1 flex-col gap-1">
            @if(isset($title) || isset($badges))
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    @isset($title)
                        <p class="min-w-0 text-sm font-medium [overflow-wrap:anywhere] text-zinc-800 dark:text-white" data-card-list-title>{{ $title }}</p>
                    @endisset

                    @isset($badges)
                        <div class="flex flex-wrap items-center gap-1" data-card-list-badges>{{ $badges }}</div>
                    @endisset
                </div>
            @endif

            @if($slot->hasActualContent())
                <div class="text-sm [overflow-wrap:anywhere] text-zinc-500 dark:text-zinc-400" data-card-list-body>{{ $slot }}</div>
            @endif
        </div>
    </div>

    @isset($details)
        <div
            class="min-w-0 text-sm [overflow-wrap:anywhere] text-zinc-500 dark:text-zinc-400 card-rows:flex-1 card-rows:md:w-(--card-list-details) card-rows:md:flex-none"
            data-card-list-details
        >
            {{ $details }}
        </div>
    @endisset

    @if(isset($action) || isset($menu))
        <div
            class="mt-auto flex items-center gap-2 card-rows:ms-auto card-rows:mt-0 card-rows:md:w-(--card-list-actions) card-rows:md:shrink-0"
            data-card-list-actions
        >
            @isset($action)
                <div class="flex min-w-0 flex-1 *:w-full card-rows:flex-none" data-card-list-action>{{ $action }}</div>
            @endisset

            @isset($menu)
                <div class="ms-auto flex shrink-0" data-card-list-menu>{{ $menu }}</div>
            @endisset
        </div>
    @endif
</li>

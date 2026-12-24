@php
    $open = $item->active();
    $badge = $item->shownBadge();
    $showingTotal = $item->badge === null;
    $badgeClasses = $showingTotal ? 'group-data-open/disclosure-button:hidden' : '';
@endphp

@if($item->icon)
    <ui-disclosure class="group/disclosure in-data-flux-sidebar-collapsed-desktop:hidden" @if($open) open @endif data-flux-sidebar-group>
        <flux:tooltip position="right" class="block min-w-0">
            <button
                type="button"
                @class([
                    'group/disclosure-button my-px flex h-8 w-full min-w-0 items-center rounded-lg border-1 border-transparent text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 in-data-flux-sidebar-on-mobile:h-10 dark:text-white/80 dark:hover:bg-white/[7%] dark:hover:text-white',
                    $wrappingRowClasses => $wrapLabels,
                ])
                @if($open) data-open @endif
                @if($item->tooltip !== null) data-navigation-tooltip @endif
            >
                <div class="px-3">
                    @include('partials.navigation.icon', ['icon' => $item->icon, 'color' => $item->iconColor, 'variant' => 'outline', 'class' => 'size-4'])
                </div>

                <span
                    data-navigation-label
                    @class(['flex-1 text-left text-sm font-medium rtl:text-right', 'truncate' => ! $wrapLabels, $wrappingLabelClasses => $wrapLabels])
                >
                    {{ $item->label }}
                </span>

                @if($badge !== null)
                    <flux:navlist.badge :color="$item->shownBadgeColor()" :data-navigation-total="$showingTotal" :class="trim('ms-3 '.$badgeClasses)">
                        {{ $badge }}
                    </flux:navlist.badge>
                @endif

                <div class="ps-3 pe-2.5">
                    <flux:icon.chevron-down class="hidden size-3! group-data-open/disclosure-button:block" />
                    <flux:icon.chevron-right class="block size-3! group-data-open/disclosure-button:hidden rtl:rotate-180" />
                </div>
            </button>

            <flux:tooltip.content class="hidden cursor-default">{{ $item->tooltip ?? $item->label }}</flux:tooltip.content>
        </flux:tooltip>

        <div class="relative hidden min-w-0 ps-7 data-open:block" @if($open) data-open @endif>
            <div class="absolute inset-y-[3px] start-0 ms-5 w-px bg-zinc-200 dark:bg-white/30"></div>

            <div class="flex flex-col">
                @foreach($item->children as $child)
                    {{ $child->render($style) }}
                @endforeach
            </div>
        </div>
    </ui-disclosure>

    <flux:dropdown
        hover
        class="not-in-data-flux-sidebar-collapsed-desktop:hidden in-data-flux-sidebar-on-mobile:hidden"
        position="right"
        align="start"
        data-flux-sidebar-group-dropdown
    >
        <button
            type="button"
            class="group/disclosure-button my-px flex h-8 w-full items-center gap-3 rounded-lg border-1 border-transparent px-3 text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 in-data-flux-menu:px-2 in-data-flux-menu:text-zinc-800 in-data-flux-menu:hover:bg-zinc-50 in-data-flux-sidebar-collapsed-desktop:not-in-data-flux-menu:w-10 in-data-flux-sidebar-collapsed-desktop:not-in-data-flux-menu:justify-center data-open:bg-zinc-800/5 data-open:text-zinc-800 in-data-flux-menu:data-open:bg-zinc-50 dark:text-white/80 dark:hover:bg-white/[7%] dark:hover:text-white in-data-flux-menu:dark:text-white dark:in-data-flux-menu:hover:bg-zinc-600 dark:data-open:bg-white/[7%] dark:data-open:text-white dark:in-data-flux-menu:data-open:bg-zinc-600"
            aria-label="{{ $item->label }}"
        >
            <div class="relative">
                @include('partials.navigation.icon', [
                    'icon' => $item->icon,
                    'color' => $item->iconColor,
                    'variant' => 'outline',
                    'class' => $item->iconColor ? 'size-4' : 'in-data-flux-menu:text-zinc-400 in-data-flux-menu:dark:text-white/80 in-data-flux-menu:[[data-flux-sidebar-group-dropdown]>button:hover_&]:text-current [[data-flux-sidebar-group-dropdown]>button[data-open]_&]:text-current size-4',
                ])
            </div>

            <span class="hidden flex-1 text-start text-sm leading-none font-medium text-zinc-800 in-data-flux-menu:block dark:text-white">
                {{ $item->label }}
            </span>

            @if($badge !== null)
                <flux:navlist.badge
                    :color="$item->shownBadgeColor()"
                    :data-navigation-total="$showingTotal"
                    :class="trim('hidden in-data-flux-menu:block '.$badgeClasses)"
                >
                    {{ $badge }}
                </flux:navlist.badge>
            @endif

            <div class="hidden in-data-flux-menu:block">
                <flux:icon.chevron-right
                    variant="outline"
                    class="[[data-flux-sidebar-group-dropdown]>button:hover_&]:text-current [[data-flux-sidebar-group-dropdown]>button[data-open]_&]:text-current ms-auto size-4 text-zinc-400 rtl:hidden"
                />
                <flux:icon.chevron-left
                    variant="outline"
                    class="[[data-flux-sidebar-group-dropdown]>button:hover_&]:text-current [[data-flux-sidebar-group-dropdown]>button[data-open]_&]:text-current ms-auto hidden size-4 text-zinc-400 rtl:inline"
                />
            </div>
        </button>

        <flux:menu>
            <flux:menu.group>
                <flux:menu.heading>
                    {{ $item->tooltip ?? $item->label }}

                    @if($item->badge !== null)
                        <flux:navlist.badge :color="$item->badgeColor" class="ms-2">{{ $item->badge }}</flux:navlist.badge>
                    @endif
                </flux:menu.heading>

                @foreach($item->children as $child)
                    {{ $child->render($style) }}
                @endforeach
            </flux:menu.group>
        </flux:menu>
    </flux:dropdown>
@else
    <ui-disclosure class="group/disclosure in-data-flux-sidebar-collapsed-desktop:hidden" @if($open) open @endif data-flux-sidebar-group>
        <flux:tooltip position="right" class="block min-w-0">
            <button
                type="button"
                @class([
                    'group/disclosure-button my-px flex h-8 w-full min-w-0 items-center rounded-lg border-1 border-transparent text-zinc-500 hover:bg-zinc-800/5 hover:text-zinc-800 in-data-flux-sidebar-on-mobile:h-10 dark:text-white/80 dark:hover:bg-white/[7%] dark:hover:text-white',
                    $wrappingRowClasses => $wrapLabels,
                ])
                @if($open) data-open @endif
                @if($item->tooltip !== null) data-navigation-tooltip @endif
            >
                <div class="ps-3.5 pe-3.5">
                    <flux:icon.chevron-down class="hidden size-3! group-data-open/disclosure-button:block" />
                    <flux:icon.chevron-right class="block size-3! group-data-open/disclosure-button:hidden rtl:rotate-180" />
                </div>

                <span data-navigation-label @class(['text-sm font-medium', 'truncate' => ! $wrapLabels, $wrappingLabelClasses => $wrapLabels])>
                    {{ $item->label }}
                </span>

                @if($badge !== null)
                    <div class="ms-auto ps-3 pe-1.5">
                        <flux:navlist.badge :color="$item->shownBadgeColor()" :data-navigation-total="$showingTotal" :class="$badgeClasses">
                            {{ $badge }}
                        </flux:navlist.badge>
                    </div>
                @endif
            </button>

            <flux:tooltip.content class="hidden cursor-default">{{ $item->tooltip ?? $item->label }}</flux:tooltip.content>
        </flux:tooltip>

        <div class="relative hidden min-w-0 ps-7 data-open:block" @if($open) data-open @endif>
            <div class="absolute inset-y-[3px] start-0 ms-5 w-px bg-zinc-200 dark:bg-white/30"></div>

            <div class="flex flex-col">
                @foreach($item->children as $child)
                    {{ $child->render($style) }}
                @endforeach
            </div>
        </div>
    </ui-disclosure>
@endif

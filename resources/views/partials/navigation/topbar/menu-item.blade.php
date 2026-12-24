@php
    $badgeView = null;

    if ($item->shownBadge() !== null) {
        $badgeView = view('partials.navigation.topbar.badge', ['badge' => $item->shownBadge(), 'color' => $item->shownBadgeColor()]);
    }
@endphp

@if(filled($item->children) && ! $item->disabled)
    <flux:menu.submenu :icon="$item->fluxIcon('mini', 'me-2')">
        <x-slot:heading>
            @if($item->tooltip !== null || $badgeView)
                @component('partials.navigation.topbar.tooltip', ['tooltip' => $item->tooltip, 'position' => 'top', 'gap' => 10])
                    <span class="flex flex-1 items-center">{{ $item->label }} {{ $badgeView }}</span>
                @endcomponent
            @else
                {{ $item->label }}
            @endif
        </x-slot:heading>

        @foreach($item->children as $child)
            @include('partials.navigation.topbar.menu-item', ['item' => $child])
        @endforeach
    </flux:menu.submenu>
@else
    @component('partials.navigation.topbar.tooltip', ['tooltip' => $item->tooltip, 'position' => 'right', 'gap' => 10, 'hasIcon' => $item->icon !== null])
        <flux:menu.item
            :href="$item->disabled ? null : $item->href()"
            :icon="$item->fluxIcon('mini', 'me-2')"
            :suffix="$badgeView"
            :wire:navigate="$item->hasRoute() && ! $item->disabled"
            :disabled="$item->disabled"
        >
            {{ $item->label }}
        </flux:menu.item>
    @endcomponent
@endif

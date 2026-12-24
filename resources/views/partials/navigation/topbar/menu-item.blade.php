@php
    $badgeView = null;

    if ($item->shownBadge() !== null) {
        $badgeView = view('partials.navigation.topbar.badge', ['badge' => $item->shownBadge(), 'color' => $item->shownBadgeColor()]);
    }
@endphp

@if(filled($item->children) && ! $item->disabled)
    <flux:menu.submenu :icon="$item->fluxIcon('mini', 'me-2')">
        <x-slot:heading>
            @if($badgeView)
                <span class="flex flex-1 items-center">{{ $item->label }} {{ $badgeView }}</span>
            @else
                {{ $item->label }}
            @endif
        </x-slot:heading>

        @foreach($item->children as $child)
            @include('partials.navigation.topbar.menu-item', ['item' => $child])
        @endforeach
    </flux:menu.submenu>
@else
    <flux:menu.item
        :href="$item->disabled ? null : $item->href()"
        :icon="$item->fluxIcon('mini', 'me-2')"
        :suffix="$badgeView"
        :wire:navigate="$item->hasRoute() && ! $item->disabled"
        :disabled="$item->disabled"
    >
        {{ $item->label }}
    </flux:menu.item>
@endif

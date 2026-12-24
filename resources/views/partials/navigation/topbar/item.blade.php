@use('Illuminate\View\ComponentAttributeBag')

@php
    $totalAttributes = new ComponentAttributeBag();

    if ($item->badge === null && $item->total() !== null) {
        $totalAttributes = new ComponentAttributeBag(['badge:class' => 'ms-2 in-data-open:invisible', 'badge:data-navigation-total' => true]);
    }
@endphp

@if(filled($item->children) && ! $item->disabled)
    <flux:dropdown>
        @component('partials.navigation.topbar.tooltip', ['tooltip' => $item->tooltip, 'position' => 'bottom'])
            <flux:navbar.item
                :attributes="$totalAttributes"
                :icon="$item->fluxIcon('outline', 'size-5')"
                icon:trailing="chevron-down"
                :current="$item->active()"
                :badge="$item->shownBadge()"
                :badge-color="$item->shownBadgeColor()"
            >
                {{ $item->label }}
            </flux:navbar.item>
        @endcomponent

        <flux:menu>
            @foreach($item->children as $child)
                @include('partials.navigation.topbar.menu-item', ['item' => $child])
            @endforeach
        </flux:menu>
    </flux:dropdown>
@else
    @component('partials.navigation.topbar.tooltip', ['tooltip' => $item->tooltip, 'position' => 'bottom'])
        <flux:navbar.item
            :href="$item->disabled ? null : $item->href()"
            :current="$item->active()"
            :icon="$item->fluxIcon('outline', 'size-5')"
            :badge="$item->shownBadge()"
            :badge-color="$item->shownBadgeColor()"
            :wire:navigate="$item->hasRoute() && ! $item->disabled"
            :disabled="$item->disabled"
            class="disabled:cursor-default disabled:opacity-50"
        >
            {{ $item->label }}
        </flux:navbar.item>
    @endcomponent
@endif

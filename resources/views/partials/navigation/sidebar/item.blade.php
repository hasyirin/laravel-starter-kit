@if(filled($item->children) && ! $item->disabled)
    @include('partials.navigation.sidebar.parent')
@else
    <flux:sidebar.item
        :href="$item->disabled ? null : $item->href()"
        :current="$item->active()"
        :icon="$item->fluxIcon('outline', 'size-4')"
        :badge="$item->shownBadge()"
        :badge-color="$item->shownBadgeColor()"
        :wire:navigate="$item->hasRoute() && ! $item->disabled"
        :disabled="$item->disabled"
        class="disabled:cursor-default disabled:opacity-50"
    >
        {{ $item->label }}
    </flux:sidebar.item>
@endif

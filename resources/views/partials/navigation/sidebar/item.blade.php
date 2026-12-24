@php
    $wrapLabels = config()->boolean('system.navigation.wrap_labels', false);
    $wrappingRowClasses = 'h-auto! min-h-8 py-1! in-data-flux-sidebar-on-mobile:min-h-10';
    $wrappingLabelClasses = 'min-w-0 text-start whitespace-normal wrap-break-word';
@endphp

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
        :tooltip="$item->tooltip"
        :data-navigation-tooltip="$item->tooltip !== null"
        :class="Arr::toCssClasses([
            'disabled:cursor-default disabled:opacity-50',
            $wrappingRowClasses => $wrapLabels,
        ])"
    >
        <span data-navigation-label @class(['block', 'truncate' => ! $wrapLabels, $wrappingLabelClasses => $wrapLabels])>{{ $item->label }}</span>
    </flux:sidebar.item>
@endif

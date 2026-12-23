@if(filled($item->children) && ! $item->disabled)
    <flux:sidebar.group expandable :expanded="$item->active()" :icon="$item->icon" :heading="$item->label">
        @foreach($item->children as $child)
            {{ $child->render($style) }}
        @endforeach
    </flux:sidebar.group>
@else
    <flux:sidebar.item
        :href="$item->disabled ? null : $item->href()"
        :current="$item->active()"
        :icon="$item->icon"
        :badge="$item->badge"
        :wire:navigate="$item->hasRoute() && ! $item->disabled"
        :disabled="$item->disabled"
        class="disabled:cursor-default disabled:opacity-50"
    >
        {{ $item->label }}
    </flux:sidebar.item>
@endif

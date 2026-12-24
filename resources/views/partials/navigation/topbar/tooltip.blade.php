@if($tooltip === null)
    {{ $slot }}
@else
    <flux:tooltip :content="$tooltip" :position="$position" :gap="$gap ?? null" class="contents" :data-flux-menu-item-has-icon="$hasIcon ?? false">
        {{ $slot }}
    </flux:tooltip>
@endif

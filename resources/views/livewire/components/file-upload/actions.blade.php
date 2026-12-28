@if($stored)
    <flux:button
        :href="route('media.show', $item['uuid'])"
        :target="$preview === null ? null : '_blank'"
        :icon="$preview === null ? 'arrow-down-tray' : 'eye'"
        :aria-label="__($preview === null ? 'common/uploads.download' : 'common/uploads.open', ['name' => $item['name']])"
        variant="subtle"
        size="sm"
        square
    />
@endif

@unless($disabled)
    <flux:file-item.remove wire:click="remove(@js($item['uuid']))" :aria-label="__('common/uploads.remove', ['name' => $item['name']])" />
@endunless

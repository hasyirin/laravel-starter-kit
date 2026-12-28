<div class="grid gap-2">
    @if($grid)
        @php
            $showingDropzone = ! $disabled && ! $full;
        @endphp

        @if($items !== [] || $showingDropzone)
            <div
                data-file-grid
                class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4"
                @if($sorting)
                    wire:sort="sort"
                    wire:sort:config="{ draggable: '[wire\\:sort\\:item]', delay: 200, delayOnTouchOnly: true, touchStartThreshold: 5 }"
                @endif
            >
                @foreach($items as $item)
                    @php
                        $stored = ! isset($item['upload']);
                        $preview = $previews[$item['uuid']] ?? null;
                        // flux:file-item formats the size of a row in this way.
                        $size = match (true) {
                            $item['size'] < 1024 => round($item['size']).' B',
                            $item['size'] < 1024 ** 2 => round($item['size'] / 1024).' KB',
                            $item['size'] < 1024 ** 3 => round($item['size'] / 1024 ** 2).' MB',
                            default => round($item['size'] / 1024 ** 3).' GB',
                        };
                    @endphp

                    <div wire:key="{{ $item['uuid'] }}" @if($sorting) wire:sort:item="{{ $item['uuid'] }}" @endif class="min-w-0">
                        <div
                            class="relative aspect-square overflow-hidden rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white shadow-xs dark:border-white/10 dark:bg-white/10"
                        >
                            @if($preview !== null)
                                <img class="size-full object-cover" src="{{ $preview }}" alt="" />
                            @else
                                <div class="flex size-full items-center justify-center">
                                    <flux:icon name="document" variant="solid" class="size-10 text-zinc-400" />
                                </div>
                            @endif

                            @if($stored || ! $disabled)
                                <div class="absolute end-1 top-1 flex items-center rounded-lg bg-white shadow-xs dark:bg-zinc-800">
                                    @include('livewire.components.file-upload.actions')
                                </div>
                            @endif
                        </div>

                        <div class="mt-1 truncate text-sm font-medium text-zinc-500 dark:text-white/80" title="{{ $item['name'] }}">{{ $item['name'] }}</div>
                        @if($item['size'])
                            <div class="text-xs text-zinc-500">{{ $size }}</div>
                        @endif
                    </div>
                @endforeach

                @if($showingDropzone)
                    <div wire:key="dropzone" wire:sort:ignore class="min-w-0">
                        @include('livewire.components.file-upload.dropzone')
                    </div>
                @endif
            </div>
        @endif

        <flux:error name="uploads" />

        @if($disabled && $items === [])
            <flux:text>{{ __('common/uploads.none') }}</flux:text>
        @endif
    @else
        @unless($disabled || $full)
            @include('livewire.components.file-upload.dropzone')
        @endunless

        <flux:error name="uploads" />

        @if($items !== [])
            <div class="grid gap-2" @if($sorting) wire:sort="sort" @endif>
                @foreach($items as $item)
                    @php
                        $stored = ! isset($item['upload']);
                        $preview = $previews[$item['uuid']] ?? null;
                    @endphp

                    <div wire:key="{{ $item['uuid'] }}" @if($sorting) wire:sort:item="{{ $item['uuid'] }}" @endif>
                        <flux:file-item :heading="$item['name']" :size="$item['size']" :image="$preview">
                            @if($stored || ! $disabled)
                                <x-slot name="actions">
                                    @include('livewire.components.file-upload.actions')
                                </x-slot>
                            @endif
                        </flux:file-item>
                    </div>
                @endforeach
            </div>
        @elseif($disabled)
            <flux:text>{{ __('common/uploads.none') }}</flux:text>
        @endif
    @endif
</div>

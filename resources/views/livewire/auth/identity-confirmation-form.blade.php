<div class="flex flex-col gap-6">
    @forelse($methods as $available)
        @unless($loop->first)
            <flux:separator :text="__('auth/confirm-identity.separator')" />
        @endunless

        @include($available->view(), ['method' => $available, 'autofocus' => $loop->first])
    @empty
        <flux:text class="text-center">{{ __('auth/confirm-identity.none') }}</flux:text>
    @endforelse
</div>

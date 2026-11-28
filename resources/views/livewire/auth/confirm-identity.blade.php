<x-layouts::auth :title="__('auth/confirm-identity.title')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('auth/confirm-identity.heading')" :description="__('auth/confirm-identity.description')" />

        <x-auth-session-status class="text-center" :status="session('status')" />

        @forelse($methods as $method)
            @unless($loop->first)
                <flux:separator :text="__('auth/confirm-identity.separator')" />
            @endunless

            @include($method->view(), ['method' => $method])
        @empty
            <flux:text class="text-center">{{ __('auth/confirm-identity.none') }}</flux:text>
        @endforelse
    </div>
</x-layouts::auth>

@use(App\Http\Enums\Area)

<div class="flex flex-col gap-6">
    @forelse($available as $method)
        @unless($loop->first)
            <flux:separator :text="__('auth/confirm-identity.separator')" />
        @endunless

        @include($method->view(), ['method' => $method, 'autofocus' => $loop->first])
    @empty
        <flux:text class="text-center">{{ __('auth/confirm-identity.none') }}</flux:text>

        @if($showingTwoFactorHint)
            <flux:text class="text-center">
                <flux:link :href="route(Area::current()->route('settings'), ['tab' => 'security'])" wire:navigate>
                    {{ __('auth/confirm-identity.two_factor.hint') }}
                </flux:link>
            </flux:text>
        @endif
    @endforelse
</div>

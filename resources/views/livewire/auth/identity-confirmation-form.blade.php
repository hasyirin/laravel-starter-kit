@use(App\Domain\User\Enums\ConfirmationMethod)
@use(App\Http\Enums\Area)

<div class="flex flex-col gap-6">
    @forelse($available as $method)
        @continue($switchable && $method === ConfirmationMethod::TwoFactor)

        @unless($loop->first)
            <flux:separator :text="__('auth/confirm-identity.separator')" />
        @endunless

        @if($switchable && $method === ConfirmationMethod::Password)
            @include('livewire.auth.partials.confirm-identity.password-or-two-factor', ['autofocus' => $loop->first])
        @else
            @include($method->view(), ['method' => $method, 'autofocus' => $loop->first])
        @endif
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

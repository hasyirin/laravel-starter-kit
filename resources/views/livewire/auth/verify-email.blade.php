<x-layouts::app :title="__('auth/verify-email.title')">
    <flux:main container class="flex flex-col">
        <div class="m-auto flex w-full max-w-sm flex-col gap-6">
            <x-auth-header :title="__('auth/verify-email.title')" :description="__('auth/verify-email.description', ['email' => auth()->user()->email])" />

            @if(session('status') == 'verification-link-sent')
                <flux:text class="!dark:text-green-400 text-center font-medium !text-green-600">{{ __('auth/verify-email.link_sent') }}</flux:text>
            @endif

            <div class="flex flex-col items-center justify-between space-y-3">
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <flux:button type="submit" variant="primary" class="w-full">{{ __('auth/verify-email.resend') }}</flux:button>
                </form>

                <flux:link :href="route('settings')" class="text-sm" wire:navigate>{{ __('auth/verify-email.change') }}</flux:link>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <flux:button variant="ghost" type="submit" class="cursor-pointer text-sm" data-test="logout-button">
                        {{ __('common/buttons.log_out') }}
                    </flux:button>
                </form>
            </div>
        </div>
    </flux:main>
</x-layouts::app>

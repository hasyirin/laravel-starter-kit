<flux:main container class="flex flex-col">
    <div class="m-auto flex w-full max-w-sm flex-col gap-6">
        @php
            $phone = auth()->user()->phone;

            $description = match (true) {
                $phone === null => __('auth/verify-phone.no_phone'),
                ! $this->covered => __('auth/verify-phone.not_covered', ['phone' => $phone]),
                default => __('auth/verify-phone.description', ['phone' => $phone]),
            };
        @endphp

        <x-auth-header :title="__('auth/verify-phone.title')" :$description />

        @if($notice !== '')
            <flux:text class="text-center font-medium">{{ $notice }}</flux:text>
        @endif

        @if($this->covered)
            <form method="POST" wire:submit="confirm" class="flex flex-col gap-6">
                <x-field name="code">
                    <flux:otp name="code" wire:model="code" length="6" :aria-label="__('common/inputs.sms_code')" class="mx-auto" data-input-control />
                </x-field>

                <flux:button type="submit" variant="primary" class="w-full">{{ __('auth/verify-phone.submit') }}</flux:button>
            </form>
        @endif

        <div class="flex flex-col items-center justify-between space-y-3">
            @if($this->covered)
                <flux:button variant="ghost" class="cursor-pointer text-sm" wire:click="send">{{ __('auth/verify-phone.resend') }}</flux:button>
            @endif

            <flux:link :href="route('settings')" class="text-sm" wire:navigate>{{ __('auth/verify-phone.change') }}</flux:link>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button variant="ghost" type="submit" class="cursor-pointer text-sm" data-test="logout-button">
                    {{ __('common/buttons.log_out') }}
                </flux:button>
            </form>
        </div>
    </div>
</flux:main>

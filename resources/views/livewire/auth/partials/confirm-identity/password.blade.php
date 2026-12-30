<form method="POST" wire:submit="confirmPassword" class="flex flex-col gap-6">
    <x-input.password
        wire:model="password"
        name="password"
        :label="__('common/inputs.password')"
        required
        autocomplete="current-password"
        :autofocus="$autofocus ?? false"
        :placeholder="__('common/inputs.password')"
    >
        @if($switchable ?? false)
            <x-slot:actions>
                <flux:button
                    size="xs"
                    variant="ghost"
                    icon="device-phone-mobile"
                    :tooltip="__('auth/confirm-identity.use_two_factor')"
                    :aria-label="__('auth/confirm-identity.use_two_factor')"
                    data-test="use-two-factor-button"
                    x-on:click="toggleInput()"
                />
            </x-slot:actions>
        @endif
    </x-input.password>

    <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">{{ __('common/buttons.confirm') }}</flux:button>
</form>

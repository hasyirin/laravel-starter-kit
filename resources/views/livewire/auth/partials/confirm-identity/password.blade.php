<form wire:submit="confirmPassword" class="flex flex-col gap-6">
    <x-input.password
        wire:model="password"
        name="password"
        :label="__('common/inputs.password')"
        required
        autocomplete="current-password"
        :autofocus="$autofocus ?? false"
        :placeholder="__('common/inputs.password')"
    />

    <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">{{ __('common/buttons.confirm') }}</flux:button>
</form>

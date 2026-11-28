<form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
    @csrf

    <x-input.password
        name="password"
        :label="__('common/inputs.password')"
        required
        autocomplete="current-password"
        :placeholder="__('common/inputs.password')"
    />

    <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-password-button">{{ __('common/buttons.confirm') }}</flux:button>
</form>

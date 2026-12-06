<form wire:submit="confirmCode" class="flex flex-col gap-6">
    <div @if($autofocus ?? false) x-data x-init="$nextTick(() => $el.querySelector('input')?.focus())" @endif>
        <x-field name="code" :label="__('auth/confirm-identity.two_factor.label')">
            <flux:otp wire:model="code" length="6" name="code" :aria-label="__('auth/confirm-identity.two_factor.label')" data-input-control />
        </x-field>
    </div>

    <flux:button variant="primary" type="submit" class="w-full" data-test="confirm-code-button">{{ __('common/buttons.confirm') }}</flux:button>
</form>

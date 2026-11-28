@use(App\Domain\User\Enums\UserStatus)

<div>
    <flux:modal wire:model="showing" class="max-w-md">
        @if($showing)
            @if($user->status === UserStatus::Deactivated)
                <form wire:submit="activate" class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('user/users.activation.heading', ['name' => $user->name]) }}</flux:heading>

                        <flux:subheading>{{ __('user/users.activation.description') }}</flux:subheading>
                    </div>

                    <x-input.password wire:model="password" :label="__('common/inputs.password')" required autocomplete="current-password" />

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('common/buttons.cancel') }}</flux:button>
                        </flux:modal.close>

                        <flux:button variant="primary" type="submit">{{ __('user/users.activation.action') }}</flux:button>
                    </div>
                </form>
            @else
                <form wire:submit="deactivate" class="space-y-6">
                    <div>
                        <flux:heading size="lg">{{ __('user/users.deactivation.heading', ['name' => $user->name]) }}</flux:heading>

                        <flux:subheading>{{ __('user/users.deactivation.description') }}</flux:subheading>
                    </div>

                    <x-textarea wire:model="reason" :label="__('user/users.deactivation.reason')" rows="3" required />

                    <x-input.password wire:model="password" :label="__('common/inputs.password')" required autocomplete="current-password" />

                    <div class="flex justify-end gap-2">
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('common/buttons.cancel') }}</flux:button>
                        </flux:modal.close>

                        <flux:button variant="danger" type="submit">{{ __('user/users.deactivation.action') }}</flux:button>
                    </div>
                </form>
            @endif
        @endif
    </flux:modal>
</div>

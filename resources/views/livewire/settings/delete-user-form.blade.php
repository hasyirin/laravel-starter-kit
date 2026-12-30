<div>
    <x-card>
        <x-slot:heading level="2">
            {{ __('user/settings.delete_account.heading') }}
        </x-slot:heading>

        <flux:text>{{ __('user/settings.delete_account.description') }}</flux:text>

        <x-slot:footer>
            @if(! $hidden)
                <flux:card.actions>
                    <flux:button variant="danger" wire:click="show">{{ __('user/settings.delete_account.button') }}</flux:button>
                </flux:card.actions>
            @endif
        </x-slot:footer>
    </x-card>

    <flux:modal wire:model="showingDeleteModal" focusable class="max-w-lg">
        <form method="POST" wire:submit="delete" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('user/settings.delete_account.confirm.heading') }}</flux:heading>

                <flux:subheading>{{ __('user/settings.delete_account.confirm.description') }}</flux:subheading>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row sm:justify-end" data-form-buttons>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('common/buttons.cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" type="submit">{{ __('user/settings.delete_account.submit') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>

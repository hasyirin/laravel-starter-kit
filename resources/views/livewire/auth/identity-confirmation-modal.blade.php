<div>
    {{-- x-trap pauses the focus trap of a Filament modal underneath, and the Escape stop keeps its window Escape handler from closing it. --}}
    <flux:modal wire:model="showing" class="max-w-md" x-on:keydown.escape.stop x-trap.noreturn="$wire.showing">
        @if($showing)
            <div class="space-y-6">
                <flux:heading size="lg">{{ __('auth/confirm-identity.heading') }}</flux:heading>

                <livewire:auth.identity-confirmation-form :$host :$methods :key="'identity-confirmation-form-'.$host.'-'.collect($methods)->join(',')" />
            </div>
        @endif
    </flux:modal>
</div>

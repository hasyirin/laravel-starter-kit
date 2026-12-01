<x-layouts::auth :title="__('auth/confirm-identity.title')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('auth/confirm-identity.heading')" :description="__('auth/confirm-identity.description')" />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <livewire:auth.identity-confirmation-form :$method />
    </div>
</x-layouts::auth>

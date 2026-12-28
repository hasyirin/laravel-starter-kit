<div>
    <x-card-list :has-more="$this->countries->hasMorePages()" :label="__('geography/countries.country')">
        <x-slot:filters>
            <x-input
                wire:model.live.debounce="search"
                class="max-w-xs"
                :placeholder="__('geography/countries.country')"
                :aria-label="__('geography/countries.country')"
            />
        </x-slot:filters>

        @foreach($this->countries->items() as $country)
            <x-card-list.item wire:key="country-{{ $country->id }}">
                <x-slot:checkbox>
                    <x-checkbox wire:model="selected" value="{{ $country->id }}" aria-label="{{ $country->name }}" no-error-message />
                </x-slot:checkbox>
                <x-slot:title>
                    {{ $country->name }}
                </x-slot:title>
                <x-slot:badges>
                    <flux:badge size="sm">{{ $country->code }}</flux:badge>
                </x-slot:badges>
                <x-slot:details>
                    {{ __('geography/countries.states_count') }}: {{ $country->states_count }}
                </x-slot:details>
                <x-slot:action>
                    <flux:button size="sm" wire:click="view">{{ __('common/buttons.view') }}</flux:button>
                </x-slot:action>
            </x-card-list.item>
        @endforeach
    </x-card-list>
</div>

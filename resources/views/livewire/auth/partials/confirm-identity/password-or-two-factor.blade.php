<div x-data="passwordOrTwoFactor(@js($errors->has('code')))">
    <div x-ref="password" x-show="!showingCode" @if($errors->has('code')) x-cloak @endif>
        @include('livewire.auth.partials.confirm-identity.password', ['autofocus' => $autofocus, 'switchable' => true])
    </div>

    <div x-ref="code" x-show="showingCode" @unless($errors->has('code')) x-cloak @endunless>
        @include('livewire.auth.partials.confirm-identity.two-factor', ['autofocus' => false, 'switchable' => true])
    </div>
</div>

{{-- The identity dialog keeps this form when it closes, so the form goes back to the password then. --}}
{{-- x-show shows an element in the next animation frame, so the focus waits for that frame. --}}
<div
    x-data="{
        showingCode: @js($errors->has('code')),
        dialog: null,
        showPassword: null,
        init() {
            this.dialog = this.$el.closest('dialog');
            this.showPassword = () => (this.showingCode = false);
            this.dialog?.addEventListener('close', this.showPassword);
        },
        destroy() {
            this.dialog?.removeEventListener('close', this.showPassword);
        },
        toggleInput() {
            this.showingCode = ! this.showingCode;

            this.$nextTick(() => requestAnimationFrame(() => {
                const field = this.showingCode ? this.$refs.code : this.$refs.password;

                field.querySelector('input')?.focus();
            }));
        },
    }"
>
    <div x-ref="password" x-show="!showingCode" @if($errors->has('code')) x-cloak @endif>
        @include('livewire.auth.partials.confirm-identity.password', ['autofocus' => $autofocus, 'switchable' => true])
    </div>

    <div x-ref="code" x-show="showingCode" @unless($errors->has('code')) x-cloak @endunless>
        @include('livewire.auth.partials.confirm-identity.two-factor', ['autofocus' => false, 'switchable' => true])
    </div>
</div>

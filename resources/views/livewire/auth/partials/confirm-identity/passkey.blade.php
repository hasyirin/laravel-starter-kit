<div x-on:passkey-confirmed="$wire.confirmPasskey()">
    <x-passkey-verify
        options-route="passkey.confirm-options"
        submit-route="passkey.confirm"
        :label="__('user/passkeys.confirm.button')"
        :loading-label="__('user/passkeys.confirm.loading')"
        :separator="false"
        event="passkey-confirmed"
    />
</div>

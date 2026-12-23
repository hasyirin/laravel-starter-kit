export default function passkeyVerify(routes, event) {
    return {
        supported: false,
        loading: false,
        error: null,

        init() {
            this.updateSupport();

            window.addEventListener('passkeys:ready', () => this.updateSupport(), { once: true });
        },

        updateSupport() {
            this.supported = Boolean(window.Passkeys?.isSupported());
        },

        async verify() {
            this.loading = true;
            this.error = null;

            try {
                const response = await window.Passkeys.verify({ routes });

                if (event) {
                    this.$dispatch(event);

                    return;
                }

                window.Livewire.navigate(response.redirect);
            } catch (error) {
                if (error.name !== 'UserCancelledError') {
                    this.error = error.message;
                }
            } finally {
                this.loading = false;
            }
        },
    };
}

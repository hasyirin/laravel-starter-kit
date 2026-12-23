export default function passwordOrTwoFactor(showingCode) {
    return {
        showingCode,
        dialog: null,
        showPassword: null,

        // The identity dialog keeps this form when it closes, so the form goes back to the password then.
        init() {
            this.dialog = this.$el.closest('dialog');
            this.showPassword = () => (this.showingCode = false);
            this.dialog?.addEventListener('close', this.showPassword);
        },

        destroy() {
            this.dialog?.removeEventListener('close', this.showPassword);
        },

        // x-show shows an element in the next animation frame, so the focus waits for that frame.
        toggleInput() {
            this.showingCode = !this.showingCode;

            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    const field = this.showingCode ? this.$refs.code : this.$refs.password;

                    field.querySelector('input')?.focus();
                }),
            );
        },
    };
}

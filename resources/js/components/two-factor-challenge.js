export default function twoFactorChallenge(showingRecoveryInput) {
    return {
        showingRecoveryInput,
        code: '',
        recovery_code: '',

        init() {
            if (!this.showingRecoveryInput) {
                this.focusCode();
            }
        },

        focusCode() {
            this.$nextTick(() => this.$refs.code?.querySelector('input')?.focus());
        },

        // x-show shows an element in the next animation frame, so the focus waits for that frame.
        toggleInput() {
            this.showingRecoveryInput = !this.showingRecoveryInput;

            this.code = '';
            this.recovery_code = '';

            this.$nextTick(() =>
                requestAnimationFrame(() => {
                    if (this.showingRecoveryInput) {
                        this.$refs.recovery_code?.focus();

                        return;
                    }

                    this.focusCode();
                }),
            );
        },
    };
}

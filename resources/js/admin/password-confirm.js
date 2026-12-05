/*
 * Recent password confirmation dialog (livewire/admin/partials/confirm-password-modal).
 * The dialog is inserted by a Livewire morph, where the native `autofocus` attribute is not
 * honoured, so focus the password field once Alpine initialises the dialog root.
 */
export function registerPasswordConfirm(Alpine) {
    Alpine.data('agPasswordConfirm', () => ({
        init() {
            const root = this.$el;
            this.$nextTick(() => root.querySelector('input[type="password"]')?.focus());
        },
    }));
}

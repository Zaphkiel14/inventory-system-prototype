/**
 * x-data="unsavedGuard('<modal name>')" on a long form inside a modal. Any typing or choosing marks the form touched;
 * tryClose() then asks before throwing the work away. A clean form closes at once. Buttons that change the form
 * without typing (add or remove a line) carry data-edits.
 */
export function registerUnsavedGuard(Alpine) {
    Alpine.data('unsavedGuard', (modal) => ({
        touched: false,

        init() {
            const mark = () => (this.touched = true)

            for (const type of ['input', 'change', 'field-edited']) {
                this.$el.addEventListener(type, mark)
            }

            this.$el.addEventListener('click', (event) => event.target.closest('[data-edits]') && mark())
            this.$el.closest('dialog')?.addEventListener('close', () => (this.touched = false))
        },

        tryClose() {
            if (! this.touched) {
                this.$flux.modal(modal).close()

                return
            }

            this.$dispatch('confirm-action', {
                title: 'Discard changes?',
                message: 'What you entered here has not been saved.',
                confirmLabel: 'Discard changes',
                cancelLabel: 'Keep editing',
                destructive: true,
                run: () => this.$flux.modal(modal).close(),
            })
        },
    }))
}

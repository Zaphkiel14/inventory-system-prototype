/**
 * Alpine data for <x-confirm-dialog>: one shared confirmation dialog, opened with the `confirm-action` browser event.
 * Text is shown with x-text only. Focus returns to the element that opened it.
 */
export function registerConfirmDialog(Alpine) {
    Alpine.data('confirmDialog', () => ({
        d: { title: '', message: '', confirmLabel: 'Confirm', cancelLabel: 'Cancel', destructive: false },
        run: null,
        opener: null,

        show(detail) {
            this.d = { title: '', message: '', confirmLabel: 'Confirm', cancelLabel: 'Cancel', destructive: false, ...detail }
            this.run = typeof detail.run === 'function' ? detail.run : null
            // A submit button is disabled while Livewire handles its form, which drops focus to <body> before the
            // confirmation is asked for; `opener` names where to return in that case.
            const active = document.activeElement

            this.opener = detail.opener && ! active?.matches?.('input, textarea, select, button, a[href]')
                ? detail.opener
                : this.focusTargetFor(active)

            this.$flux.modal('confirm-action').show()

            // Destructive actions start on Cancel so Enter can't delete by accident.
            this.$nextTick(() => setTimeout(() => {
                // The dialog has its own x-data (Flux), so x-ref isn't visible from here: look the buttons up in the DOM.
                const dialog = document.querySelector('dialog[data-modal="confirm-action"]')
                const selector = this.d.destructive || this.d.focusCancel ? '[data-confirm-cancel]' : '[data-confirm-primary]'

                dialog?.querySelector(selector)?.focus()
            }, 30))
        },

        cancel() {
            this.run = null
            this.$flux.modal('confirm-action').close()
            this.restoreFocus()
        },

        confirm() {
            const run = this.run

            this.run = null
            this.$flux.modal('confirm-action').close()
            this.restoreFocus()

            if (run) {
                run()
            }
        },

        /** A menu item disappears when its dropdown closes, so return to the dropdown's own trigger button instead. */
        focusTargetFor(element) {
            const dropdown = element?.closest?.('ui-dropdown')

            if (! dropdown || ! element.closest('ui-menu, [popover], [data-flux-menu]')) {
                return element
            }

            return [...dropdown.querySelectorAll('button, a[href]')]
                .find((candidate) => ! candidate.closest('ui-menu, [popover], [data-flux-menu]')) ?? element
        },

        restoreFocus() {
            const opener = this.opener

            setTimeout(() => opener?.isConnected && opener.focus(), 60)
        },
    }))
}

/**
 * Alpine data for <x-field-hint>: a tooltip in the browser's top layer, under its "?" button (above it when there is
 * no room). Escape closes only the tooltip: it is caught before a surrounding modal sees it.
 */
const GAP = 6
const EDGE = 8
const LEAVE_DELAY = 150

export function registerFieldHint(Alpine) {
    Alpine.data('fieldHint', () => ({
        timer: null,
        listeners: null,

        show() {
            clearTimeout(this.timer)

            const { tip } = this.$refs

            if (! tip?.isConnected || tip.matches(':popover-open')) return

            tip.showPopover()
            this.place()

            this.listeners = new AbortController()
            const options = { capture: true, signal: this.listeners.signal }

            window.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape') return

                event.preventDefault()
                event.stopImmediatePropagation()
                this.hide()
            }, options)
            window.addEventListener('scroll', () => this.place(), options)
            window.addEventListener('resize', () => this.place(), options)
        },

        place() {
            const { button, tip } = this.$refs

            if (! button || ! tip) return

            const anchor = button.getBoundingClientRect()
            const width = document.documentElement.clientWidth
            const height = document.documentElement.clientHeight
            const left = Math.min(Math.max(EDGE, anchor.left + anchor.width / 2 - tip.offsetWidth / 2), width - tip.offsetWidth - EDGE)
            const below = anchor.bottom + GAP
            const top = below + tip.offsetHeight > height - EDGE ? anchor.top - GAP - tip.offsetHeight : below

            Object.assign(tip.style, { left: `${left}px`, top: `${top}px` })
        },

        /** Waits a moment, so the pointer can cross the gap onto the tooltip (WCAG 1.4.13). */
        leave() {
            clearTimeout(this.timer)
            this.timer = setTimeout(() => this.hide(), LEAVE_DELAY)
        },

        hide() {
            clearTimeout(this.timer)
            this.listeners?.abort()

            const { tip } = this.$refs

            if (tip?.matches(':popover-open')) tip.hidePopover()
        },

        destroy() {
            this.hide()
        },
    }))
}

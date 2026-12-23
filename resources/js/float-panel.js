/**
 * x-float-panel="open": shows a dropdown panel in the browser's top layer, attached to the component's
 * x-ref="trigger". The panel takes no space in the page, so opening it inside a modal never makes the modal scroll.
 *
 * The panel needs popover="manual" and wire:ignore.self (a Livewire update would strip its position). Its x-ref="list"
 * is the part that scrolls, capped to the room on screen and inside the modal. The panel opens upward when it doesn't
 * fit below and there is more room above.
 */
const GAP = 4
const EDGE = 8
const LIST_MAX = 240
const LIST_MIN = 96

export function registerFloatPanel(Alpine) {
    Alpine.directive('float-panel', (panel, { expression }, { evaluate, evaluateLater, effect, cleanup }) => {
        const isOpen = evaluateLater(expression)
        let upward = false

        const place = (chooseSide) => {
            const { trigger, list } = evaluate('$refs')

            if (! trigger || ! list) return

            const rect = trigger.getBoundingClientRect()
            const view = window.visualViewport
            const viewTop = view?.offsetTop ?? 0
            const viewBottom = viewTop + (view?.height ?? window.innerHeight)
            // Inside a modal the panel stays within the modal's edges too.
            const modal = panel.closest('dialog')?.getBoundingClientRect()
            const top = Math.max(viewTop, modal?.top ?? viewTop)
            const bottom = Math.min(viewBottom, modal?.bottom ?? viewBottom)
            const below = bottom - rect.bottom - GAP - EDGE
            const above = rect.top - top - GAP - EDGE
            const aroundList = panel.offsetHeight - list.offsetHeight

            if (chooseSide) {
                upward = Math.min(list.scrollHeight, LIST_MAX) + aroundList > below && above > below
            }

            const room = (upward ? above : below) - aroundList

            list.style.maxHeight = `${Math.max(LIST_MIN, Math.min(LIST_MAX, room))}px`

            Object.assign(panel.style, {
                left: `${rect.left}px`,
                right: 'auto',
                width: `${rect.width}px`,
                top: upward ? 'auto' : `${rect.bottom + GAP}px`,
                bottom: upward ? `${document.documentElement.clientHeight - rect.top + GAP}px` : 'auto',
            })
        }

        const onScroll = (event) => {
            if (! (event.target instanceof Node && panel.contains(event.target))) place(false)
        }
        const onResize = () => place(true)

        const stop = () => {
            window.removeEventListener('scroll', onScroll, true)
            window.removeEventListener('resize', onResize)
            window.visualViewport?.removeEventListener('resize', onResize)
        }

        effect(() => isOpen((open) => {
            // A Livewire update also runs this on a detached copy, which can't be shown.
            if (! panel.isConnected || open === panel.matches(':popover-open')) return

            if (! open) {
                stop()
                panel.hidePopover()

                return
            }

            panel.showPopover()
            // The options are rendered by x-for, so measure once Alpine is done.
            Alpine.nextTick(() => place(true))
            place(true)
            window.addEventListener('scroll', onScroll, true)
            window.addEventListener('resize', onResize)
            window.visualViewport?.addEventListener('resize', onResize)
        }))

        cleanup(stop)
    })
}

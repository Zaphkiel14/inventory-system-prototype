import { driver } from 'driver.js'
import 'driver.js/dist/driver.css'

/**
 * Find a tour anchor (data-tour="<key>") at the moment its step is shown, so Livewire morphs and
 * wire:navigate swaps never leave the tour holding a stale node. Hidden anchors (a collapsed sidebar,
 * the off-canvas mobile drawer) resolve to undefined, and driver.js then centres the popover instead.
 */
function findAnchor(key) {
    if (!key) return undefined

    const candidates = document.querySelectorAll(`[data-tour="${CSS.escape(key)}"]`)

    for (const el of candidates) {
        // Open a closed sidebar group so its item can be spotlighted.
        const group = el.closest('ui-disclosure[data-flux-sidebar-group]')

        if (group && !group.hasAttribute('open')) {
            group.querySelector(':scope > button')?.click()
        }

        // Off-canvas counts as hidden: the closed mobile sidebar is translated out of the viewport.
        const rect = el.getBoundingClientRect()
        const onScreen = rect.width > 0 && rect.height > 0 && rect.right > 0 && rect.left < window.innerWidth

        if (onScreen && getComputedStyle(el).visibility !== 'hidden') {
            return el
        }
    }

    return undefined
}

function storageGet(key) {
    try {
        return window.localStorage.getItem(key)
    } catch {
        return null
    }
}

function storageSet(key, value) {
    try {
        window.localStorage.setItem(key, value)
    } catch {
        // Private mode or blocked storage: the tour simply runs again next visit.
    }
}

// Replica modals are <flux:modal name="demo-..."> dialogs. Flux opens them with showModal(), so they sit in the
// browser's top layer. driver.js 1.14 handles that itself: when the highlighted element is inside an open
// <dialog>, it mounts its overlay and popover in a top-layer .driver-layer inside that dialog. The tour only has
// to open the right modal before highlighting a step inside it, and close it before a step outside it.
const DEMO_MODALS = 'dialog[data-modal^="demo-"]'

function openDemoDialogs() {
    return [...document.querySelectorAll(`${DEMO_MODALS}[open]`)]
}

function waitUntil(test, timeout = 800) {
    return new Promise((resolve) => {
        const started = performance.now()
        const tick = () => (test() || performance.now() - started > timeout ? resolve() : requestAnimationFrame(tick))
        tick()
    })
}

/** Open the named demo modal (or none) and close every other one, then wait for the dialogs to settle. */
async function showOnlyModal(name) {
    openDemoDialogs()
        .filter((dialog) => dialog.dataset.modal !== name)
        .forEach((dialog) => window.Flux?.modal(dialog.dataset.modal).close())

    const target = name ? document.querySelector(`dialog[data-modal="${CSS.escape(name)}"]`) : null

    if (target && !target.open) {
        window.Flux?.modal(name).show()
    }

    await waitUntil(() => openDemoDialogs().every((dialog) => dialog === target) && (!target || target.open))
    // One more frame so the dialog's layout (and its entry transition) is in place before driver.js measures it.
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 120)))
}

/**
 * x-data="onboardingTour({ steps, autoStart, storageKey, completeOnFinish })"
 *
 * steps: [{ anchor: 'receiving.add', title, description, side?, align?, modal? }]
 *   modal: the name of a demo <flux:modal> the anchor lives in; it is opened for that step and closed after.
 * storageKey: when set, auto-start only while localStorage[storageKey] is empty, and set it once the tour ends.
 * completeOnFinish: call $wire.complete() after the last step (the staff sandbox tour).
 */
function onboardingTour(config = {}) {
    const stepConfigs = config.steps ?? []

    return {
        tour: null,
        finished: false,
        switching: false,

        init() {
            const autoStart = config.autoStart ?? true
            const alreadyDone = config.storageKey && storageGet(config.storageKey)

            // If someone closes a demo modal (Esc, click outside, Cancel) while the tour is showing a step
            // inside it, end the tour instead of leaving a popover pointing at nothing.
            this.onDialogClose = (event) => {
                if (!this.tour || this.switching || !event.target.matches?.(DEMO_MODALS)) return

                const current = stepConfigs[this.tour.getActiveIndex() ?? -1]

                if (current?.modal === event.target.dataset.modal) {
                    this.tour.destroy()
                }
            }
            document.addEventListener('close', this.onDialogClose, true)

            if (autoStart && !alreadyDone) {
                // Let Livewire, Flux and the persisted sidebar settle before measuring anchors.
                requestAnimationFrame(() => setTimeout(() => this.start(), 150))
            }
        },

        destroy() {
            document.removeEventListener('close', this.onDialogClose, true)
            this.tour?.destroy()
            this.tour = null
        },

        /** Move to another step, opening or closing the demo modal that step needs first. */
        async go(direction) {
            if (this.switching || !this.tour) return

            const index = this.tour.getActiveIndex() ?? 0

            if (direction > 0 && !this.tour.hasNextStep()) {
                this.finished = true
                this.tour.moveNext()

                return
            }

            this.switching = true
            await showOnlyModal(stepConfigs[index + direction]?.modal ?? null)
            this.switching = false

            if (!this.tour) return

            direction > 0 ? this.tour.moveNext() : this.tour.movePrevious()
        },

        async start() {
            this.tour?.destroy()
            this.finished = false

            if (stepConfigs.length === 0) return

            const steps = stepConfigs.map((step) => ({
                element: () => findAnchor(step.anchor),
                popover: {
                    title: step.title ?? '',
                    description: step.description ?? '',
                    side: step.side ?? 'bottom',
                    align: step.align ?? 'start',
                },
            }))

            this.switching = true
            await showOnlyModal(stepConfigs[0].modal ?? null)
            this.switching = false

            this.tour = driver({
                steps,
                showProgress: true,
                allowClose: true,
                smoothScroll: true,
                // A darker veil in dark mode, where the default barely separates the stage from a dark page.
                overlayOpacity: document.documentElement.classList.contains('dark') ? 0.8 : 0.6,
                stagePadding: 6,
                stageRadius: 8,
                popoverClass: 'onboarding-popover',
                nextBtnText: 'Next',
                prevBtnText: 'Back',
                doneBtnText: config.doneText ?? 'Done',
                onNextClick: () => this.go(1),
                onPrevClick: () => this.go(-1),
                onDestroyed: () => {
                    // Skipped, finished or closed: never leave a demo modal open behind the tour.
                    openDemoDialogs().forEach((dialog) => window.Flux?.modal(dialog.dataset.modal).close())

                    if (config.storageKey) {
                        storageSet(config.storageKey, '1')
                    }

                    if (this.finished && config.completeOnFinish && this.$wire) {
                        this.$wire.complete()
                    }

                    activeTours.delete(this.tour)
                    this.tour = null
                },
            })

            activeTours.add(this.tour)
            this.tour.drive()
        },
    }
}

export function registerOnboardingTour(Alpine) {
    Alpine.data('onboardingTour', onboardingTour)
}

// A tour left open across wire:navigate would spotlight nodes from the previous page. Each new page's
// Alpine components start their own tour again on init, which is the re-init after livewire:navigated.
const activeTours = new Set()

document.addEventListener('livewire:navigating', () => {
    activeTours.forEach((tour) => tour.destroy())
    activeTours.clear()
    openDemoDialogs().forEach((dialog) => window.Flux?.modal(dialog.dataset.modal).close())
})

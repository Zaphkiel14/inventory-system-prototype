import { registerChart } from './chart'
import { registerDatetimePicker } from './datetime-picker'
import { registerConfirmDialog } from './confirm-dialog'
import { registerFloatPanel } from './float-panel'
import { registerFieldHint } from './field-hint'
import { registerStackTables } from './stack-table'
import { registerUnsavedGuard } from './unsaved-guard'
import { registerOnboardingTour } from './onboarding'

registerStackTables()

const register = (Alpine) => {
    registerConfirmDialog(Alpine)
    registerChart(Alpine)
    registerDatetimePicker(Alpine)
    registerFloatPanel(Alpine)
    registerFieldHint(Alpine)
    registerOnboardingTour(Alpine)
    registerUnsavedGuard(Alpine)
}

// Livewire starts Alpine on DOMContentLoaded; this module runs before that.
if (window.Alpine) {
    register(window.Alpine)
} else {
    document.addEventListener('alpine:init', () => register(window.Alpine))
}

/**
 * Returns focus to the button that opened a confirmation modal (marked data-focus-return="<modal name>") when the
 * user backs out with Go back, X or Esc. Submitting from the modal (data-confirm-submit) is skipped, so a server-side
 * close after a failure or success never steals focus, and a button that has since disappeared is ignored.
 */
const focusOpeners = {}
const submitted = new WeakSet()

document.addEventListener('click', (event) => {
    const opener = event.target.closest?.('[data-focus-return]')

    if (opener) {
        focusOpeners[opener.dataset.focusReturn] = opener
    }

    const dialog = event.target.closest?.('dialog[data-modal]')

    if (dialog) {
        event.target.closest('[data-confirm-submit]') ? submitted.add(dialog) : submitted.delete(dialog)
    }
}, true)

document.addEventListener('keydown', (event) => {
    const dialog = event.target.closest?.('dialog[data-modal]')

    if (event.key === 'Escape' && dialog) {
        submitted.delete(dialog)
    }
}, true)

document.addEventListener('close', (event) => {
    const dialog = event.target
    const opener = focusOpeners[dialog?.dataset?.modal]

    if (! opener || submitted.delete(dialog)) {
        return
    }

    setTimeout(() => opener.isConnected && opener.focus(), 60)
}, true)

/**
 * Names a Flux <dialog> after its first h2 when the modal has no explicit `label` (see views/flux/modal).
 * Runs when the dialog initialises and every time a modal opens, so conditional titles are picked up.
 */
window.nameModalFromHeading = (dialog) => {
    if (dialog.hasAttribute('aria-label')) {
        return
    }

    const heading = dialog.querySelector('h2')

    if (! heading) {
        return
    }

    heading.id ||= 'modal-title-' + Math.random().toString(36).slice(2, 10)
    dialog.setAttribute('aria-labelledby', heading.id)
}

/**
 * Modals the server opens (Flux::modal()->show()) can open before their contents arrive, leaving focus on <body>.
 * Once one is open, move focus to its [data-autofocus] element unless focus is already inside it.
 */
window.addEventListener('modal-show', (event) => {
    const name = event.detail?.name

    if (! name) {
        return
    }

    setTimeout(() => {
        const dialog = document.querySelector(`dialog[data-modal="${CSS.escape(name)}"]`)
        const target = dialog?.querySelector('[data-autofocus]')

        if (target && ! dialog.contains(document.activeElement)) {
            target.focus()
        }
    }, 150)
})

/** The control an error message belongs to. A field with both a search box and a list means the list. */
function controlFor(message) {
    const field = message.closest('[data-flux-field]')

    for (const selector of ['select', '[role="combobox"]', 'input:not([type="hidden"]), textarea', 'button']) {
        const control = [...(field?.querySelectorAll(selector) ?? [])]
            .find((element) => ! element.disabled && ! element.hasAttribute('data-field-hint') && element.checkVisibility())

        if (control) {
            return control
        }
    }

    return null
}

/** Focuses whatever comes first on screen: an invalid control, or the control (else the text) of an error message. */
function focusFirstError(form) {
    const first = [...form.querySelectorAll('[aria-invalid="true"], [data-flux-error], [data-error-summary]')]
        .find((element) => element.checkVisibility()
            && (element.matches('[aria-invalid="true"]') || element.textContent.trim() !== ''))

    if (! first) {
        return
    }

    if (first.matches('[aria-invalid="true"]')) {
        first.focus()

        return
    }

    const control = controlFor(first)

    if (control) {
        control.focus()

        return
    }

    first.tabIndex = -1
    first.focus()
}

/**
 * After a failed submit, move focus to the first invalid field of an element marked data-focus-first-invalid:
 * data-focus-first-invalid="review" names the Livewire action (or several, space separated) that submits it. Inputs
 * and the searchable selects carry aria-invalid="true" while they have an error. Errors with no field (a whole line,
 * a stock shortage) are focused as messages instead. Other commits (typing, live updates) never move focus.
 */
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ commit, succeed }) => {
        const methods = (commit.calls ?? []).map((call) => call.method)

        succeed(() => {
            requestAnimationFrame(() => requestAnimationFrame(() => {
                const form = [...document.querySelectorAll('[data-focus-first-invalid]')]
                    .find((candidate) => candidate.checkVisibility()
                        && candidate.dataset.focusFirstInvalid.split(' ').some((method) => methods.includes(method)))

                if (form) {
                    focusFirstError(form)
                }
            }))
        })
    })
})

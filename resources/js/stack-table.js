/**
 * Stacked-card tables on phones (CSS in app.css, `table.stack-table`).
 * Below md the CSS turns table rows into cards, which drops native table semantics and the column headers.
 * This puts both back: explicit ARIA roles, and a data-label on every cell (read from its column header)
 * that the CSS prints in front of the value. One class on the table is all a page needs.
 */
const ROLES = [
    ['table', 'table'],
    ['thead', 'rowgroup'],
    ['tbody', 'rowgroup'],
    ['tfoot', 'rowgroup'],
    ['tr', 'row'],
    ['th', 'columnheader'],
    ['td', 'cell'],
]

function textWithout(cell, selector) {
    const copy = cell.cloneNode(true)

    copy.querySelectorAll(selector).forEach((element) => element.remove())

    return copy.textContent.replace(/\s+/g, ' ').trim()
}

/** Text a sighted user sees: screen-reader-only labels (a checkbox's "Select") and closed tooltips don't count. */
function visibleText(cell) {
    return textWithout(cell, '.sr-only, [role="tooltip"]')
}

function toggle(element, key, on) {
    if (on && ! (key in element.dataset)) {
        element.dataset[key] = ''
    } else if (! on && key in element.dataset) {
        delete element.dataset[key]
    }
}

function enhance(table) {
    for (const [selector, role] of ROLES) {
        table.querySelectorAll(selector).forEach((element) => {
            if (element.closest('table') === table && element.getAttribute('role') !== role) {
                element.setAttribute('role', role)
            }
        })
    }

    if (table.getAttribute('role') !== 'table') {
        table.setAttribute('role', 'table')
    }

    const headerRow = table.tHead?.rows[0]
    const labels = headerRow ? [...headerRow.cells].map((cell) => textWithout(cell, '[role="tooltip"]')) : []

    for (const row of table.tBodies[0]?.rows ?? []) {
        if (row.cells.length !== labels.length) {
            // Empty states and other spanning rows: no per-cell labels.
            row.dataset.stackSpan = ''
            continue
        }

        delete row.dataset.stackSpan

        const cells = [...row.cells]

        // A first cell with no text is a checkbox or expand arrow (it rides on the title's line) or an empty spacer
        // (hidden). Either way the second cell is the title.
        const firstIsEmpty = cells.length > 1 && visibleText(cells[0]) === ''
        const hasLead = firstIsEmpty && cells[0].querySelector('input, button, svg') !== null
        const titleIndex = firstIsEmpty ? 1 : 0

        cells.forEach((cell, index) => {
            if (cell.dataset.label !== labels[index]) {
                cell.dataset.label = labels[index]
            }

            toggle(cell, 'stackLead', hasLead && index === 0)
            toggle(cell, 'stackHide', firstIsEmpty && ! hasLead && index === 0)
            toggle(cell, 'stackTitle', index === titleIndex)
        })
    }
}

export function registerStackTables() {
    let queued = false

    const run = () => {
        queued = false
        document.querySelectorAll('table.stack-table').forEach(enhance)
    }

    const schedule = () => {
        if (! queued) {
            queued = true
            requestAnimationFrame(run)
        }
    }

    new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true })

    document.addEventListener('DOMContentLoaded', schedule)
    document.addEventListener('livewire:navigated', schedule)
}

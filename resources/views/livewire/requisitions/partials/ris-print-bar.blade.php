{{--
Selection bar for batch printing RIS, shared by the Requests, Approvals and Issuances lists (SelectsRisForPrint).
The selection is kept across pages, searches and filters, so the bar stays while anything is ticked.
As on the ICS/PAR list, the selection is owned by the browser (deferred wire:model) so quick ticks never get
morphed away; the count and buttons read it live, and any wire:click sends it along with the call.
Expects: $selected (the component's selected requisition ids).
--}}
@php
    $selectedCount = number_format(count($selected));
@endphp
<div wire:key="ris-print-bar" class="mb-4 space-y-2"
    x-data="{ pdfUrl: null, pdfSelection: null }"
    x-on:open-pdf.window="pdfUrl = $event.detail.url; pdfSelection = JSON.stringify($wire.selected); window.open($event.detail.url, '_blank')">
    <div class="flex flex-wrap items-center gap-2">
        <flux:text size="sm" aria-live="polite">
            <span class="font-medium text-zinc-800 dark:text-white" x-text="$wire.selected.length.toLocaleString()">{{ $selectedCount }}</span> selected
        </flux:text>
        <flux:button size="xs" variant="ghost" wire:click="selectPage">Select page</flux:button>
        <flux:button size="xs" variant="ghost" wire:click="selectAllMatching">Select all matching</flux:button>
        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="clearSelection"
            x-show="$wire.selected.length > 0" x-cloak>Clear</flux:button>

        <div class="flex flex-wrap items-center gap-3 sm:ms-auto">
            <flux:text size="sm">Up to {{ \App\Services\Property\RisBatch::MAX_SELECTION }} requisitions or {{ number_format(\App\Services\Property\RisBatch::MAX_LINES) }} lines per batch</flux:text>
            <flux:button size="sm" variant="primary" icon="printer" wire:click="printSelected"
                x-bind:disabled="$wire.selected.length === 0">
                Print RIS (<span x-text="$wire.selected.length.toLocaleString()">{{ $selectedCount }}</span>)
            </flux:button>
        </div>
    </div>

    <flux:error name="selected" />

    {{-- Fallback for a blocked pop-up; hidden once the selection no longer matches the set the PDF was made from. --}}
    <template x-if="pdfUrl && pdfSelection === JSON.stringify($wire.selected)">
        <flux:text size="sm">
            PDF didn't open? <a x-bind:href="pdfUrl" target="_blank" rel="noopener" class="font-medium underline">Open it here</a>.
        </flux:text>
    </template>
</div>

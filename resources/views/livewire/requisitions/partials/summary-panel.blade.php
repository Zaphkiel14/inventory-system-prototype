{{-- Read-only lines and issuances of an Issued, Rejected or Cancelled request. Expects the viewing computed to be set. --}}
@php $viewing = $this->viewing; @endphp

<div class="space-y-6" wire:key="summary-panel-{{ $viewing->id }}">
    <flux:table class="stack-table">
        <flux:table.columns>
            <flux:table.column>Item</flux:table.column>
            <flux:table.column align="end">Requested</flux:table.column>
            <flux:table.column align="end"><span class="inline-flex items-center gap-1">Available <x-requisition-figure-hint figure="available" /></span></flux:table.column>
            <flux:table.column align="end">Approved</flux:table.column>
            <flux:table.column align="end">Released</flux:table.column>
            <flux:table.column align="end"><span class="inline-flex items-center gap-1">Outstanding <x-requisition-figure-hint figure="outstanding-closed" /></span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($viewing->items as $line)
                <flux:table.row :key="'line-'.$line->id">
                    <flux:table.cell class="min-w-40 whitespace-normal">
                        <flux:text variant="strong" class="font-medium">{{ $line->inventoryItem?->name ?? '—' }}</flux:text>
                        <flux:text size="sm">
                            {{ $line->inventoryItem?->item_code }} · {{ $line->inventoryItem?->unit }}
                        </flux:text>
                    </flux:table.cell>
                    <flux:table.cell align="end" variant="strong">{{ number_format($line->requested_qty) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        {{ number_format($line->available_qty) }}
                        <x-requisition-figure-hint figure="available" :item="$line->inventoryItem?->name" class="align-middle md:hidden" />
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        @if ($line->approved_qty === null)
                            <flux:text inline size="sm">—</flux:text>
                        @else
                            {{ number_format($line->approved_qty) }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ number_format($line->released_qty) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        {{ number_format($line->outstanding_qty) }}
                        <x-requisition-figure-hint figure="outstanding-closed" :item="$line->inventoryItem?->name" class="align-middle md:hidden" />
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    @include('livewire.requisitions.partials.issuance-history', ['requisition' => $viewing, 'expanded' => true])

    <div class="flex justify-end">
        <flux:modal.close>
            <flux:button variant="ghost">Close</flux:button>
        </flux:modal.close>
    </div>
</div>

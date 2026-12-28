{{-- Previous issuances of $requisition. $expanded opens the list; releasing keeps it collapsed so the release form comes last. --}}
@if ($requisition->stockIssuances->isNotEmpty())
    <details wire:ignore.self @if ($expanded) open @endif
        class="group rounded-lg border border-zinc-200 dark:border-zinc-700">
    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 text-sm font-medium text-zinc-800 dark:text-white [&::-webkit-details-marker]:hidden">
        Issuance History ({{ $requisition->stockIssuances->count() }})
        <flux:icon name="chevron-down" variant="micro" class="text-zinc-400 transition-transform group-open:rotate-180" />
    </summary>

    <div class="space-y-3 border-t border-zinc-200 p-4 dark:border-zinc-700">
        @foreach ($requisition->stockIssuances as $issuance)
            <flux:card size="sm" wire:key="issuance-{{ $issuance->id }}" class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:link class="text-sm font-medium" wire:navigate
                            :href="route('monitoring.transaction-history', ['search' => $issuance->issuance_number, 'range' => 'all'])">{{ $issuance->issuance_number }}</flux:link>
                    <flux:text size="sm">
                        {{ $issuance->released_at?->format('M d, Y h:i A') }}
                        · Released by {{ $issuance->released_by ?: '—' }}
                        · Received by {{ $issuance->received_by ?: '—' }}
                    </flux:text>
                </div>

                <flux:table class="stack-table">
                    <flux:table.columns>
                        <flux:table.column>Item</flux:table.column>
                        <flux:table.column align="end">Released</flux:table.column>
                        <flux:table.column>Batches</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($issuance->stockIssuanceItems as $issued)
                            <flux:table.row :key="'issued-'.$issued->id">
                                <flux:table.cell>{{ $issued->requisitionItem?->inventoryItem?->name ?? '—' }}</flux:table.cell>
                                <flux:table.cell align="end" variant="strong">{{ number_format($issued->released_qty) }}</flux:table.cell>
                                <flux:table.cell>
                                    @foreach ($issued->batches as $drawn)
                                        <flux:text size="sm">
                                            {{ number_format($drawn->quantity) }} from
                                            {{ $drawn->inventoryBatch?->batch_number ?? '—' }}
                                            · Lot {{ $drawn->inventoryBatch?->lot_number ?? '—' }}
                                            @if ($drawn->inventoryBatch?->expiration_date)
                                                · exp {{ $drawn->inventoryBatch->expiration_date->format('M d, Y') }}
                                            @endif
                                        </flux:text>
                                    @endforeach
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>

                @if ($issuance->remarks)
                    <flux:text size="sm">{{ $issuance->remarks }}</flux:text>
                @endif
            </flux:card>
        @endforeach
    </div>
    </details>
    @endif

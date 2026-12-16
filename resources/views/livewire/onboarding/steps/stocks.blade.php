{{-- Replica of livewire/inventory/stocks.blade.php (batch cards), fed by $demo. Read-only: no wire: actions. --}}
<flux:card variant="default">
    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <flux:heading size="xl" level="2">Inventory Stock</flux:heading>
            <flux:text class="mt-1">Browse every received batch and its remaining quantity.</flux:text>
        </div>

        <flux:radio.group variant="segmented" size="sm" aria-label="View as" class="shrink-0" data-tour="stocks.layout">
            <flux:radio value="cards" icon="squares-2x2" label="Cards" checked />
            <flux:radio value="table" icon="table-cells" label="Table" />
        </flux:radio.group>
    </div>

    <div class="mb-6 space-y-3">
        <div class="flex flex-col gap-2 md:flex-row md:items-center">
            <div class="md:flex-1">
                <flux:input aria-label="Search stock" icon="magnifying-glass" size="sm"
                    placeholder="Search item, category, batch, lot, ref, PO" data-tour="stocks.search" />
            </div>

            <div class="flex flex-wrap items-center gap-2" data-tour="stocks.filters">
                <flux:select size="sm" class="w-full sm:w-48" aria-label="Category">
                    <flux:select.option value="">All categories</flux:select.option>
                </flux:select>
                <flux:select aria-label="Filter by expiry" size="sm" class="md:w-52">
                    @foreach (\App\Livewire\Inventory\Stocks::EXPIRY_FILTERS as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select aria-label="Sort by" size="sm" class="md:w-48">
                    @foreach (\App\Livewire\Inventory\Stocks::SORTABLE as $key => $option)
                        <flux:select.option value="{{ $key }}" :selected="$key === 'received_at'">Sort: {{ $option['label'] }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button type="button" size="sm" variant="ghost" icon="bars-arrow-down" aria-label="Descending" />
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($demo['batches'] ?? [] as $batch)
            @php $pct = (int) ($batch['pct'] ?? 0); @endphp
            <flux:card size="sm" class="flex flex-col gap-4" wire:key="demo-batch-{{ $loop->index }}"
                :data-tour="$loop->first ? 'stocks.batch' : null">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <flux:text size="sm">{{ $batch['item_code'] ?? '' }}</flux:text>
                        <flux:heading class="truncate">{{ $batch['item'] ?? '' }}</flux:heading>
                        @if (! empty($batch['category']))
                            <div class="mt-1 flex flex-wrap gap-1">
                                <flux:badge size="sm" color="zinc">{{ $batch['category'] }}</flux:badge>
                            </div>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <flux:badge size="sm" :color="$batch['state_color'] ?? 'zinc'">{{ $batch['state_label'] ?? '' }}</flux:badge>
                    </div>
                </div>

                <div class="space-y-2" @if ($loop->first) data-tour="stocks.quantity" @endif>
                    <div class="flex items-baseline justify-between gap-2">
                        <flux:heading size="xl">
                            {{ number_format((int) ($batch['remaining'] ?? 0)) }}
                            <flux:text inline>{{ $batch['unit'] ?? '' }}</flux:text>
                        </flux:heading>
                        <flux:text size="sm">of {{ number_format((int) ($batch['received'] ?? 0)) }} received</flux:text>
                    </div>
                    <flux:progress :value="$pct" :color="$pct > 25 ? 'emerald' : 'amber'" />
                </div>

                <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                    @foreach ([
                        'Batch No.' => $batch['batch_number'] ?? null,
                        'Lot No.' => $batch['lot_number'] ?? null,
                        'Reference No.' => $batch['reference_number'] ?? null,
                        'Supplier' => $batch['supplier'] ?? null,
                        'Location' => $batch['location'] ?? null,
                        'Received' => $batch['received_at'] ?? null,
                    ] as $label => $value)
                        <div class="min-w-0">
                            <flux:text size="sm">{{ $label }}</flux:text>
                            <flux:text variant="strong" class="truncate">{{ $value ?? '—' }}</flux:text>
                        </div>
                    @endforeach
                    <div class="min-w-0" @if ($loop->first) data-tour="stocks.expiry" @endif>
                        <flux:text size="sm">Expiration</flux:text>
                        <flux:text variant="strong" @class([
                            'truncate',
                            'text-red-600! dark:text-red-400!' => ($batch['state_color'] ?? null) === 'red',
                            'text-amber-600! dark:text-amber-400!' => ($batch['state_color'] ?? null) === 'amber',
                        ])>{{ $batch['expiration_date'] ?? '—' }}</flux:text>
                    </div>
                </div>
            </flux:card>
        @endforeach
    </div>
</flux:card>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'stocks.batch', 'title' => 'One card per batch', 'description' => 'Every batch from Receiving shows up here with its item, state and where it came from.', 'side' => 'right'],
    ['anchor' => 'stocks.quantity', 'title' => 'Remaining quantity', 'description' => 'The bar shows how much of the batch is left. Issuances and adjustments draw it down.'],
    ['anchor' => 'stocks.expiry', 'title' => 'FEFO: first expiry, first out', 'description' => 'For items that expire, issuance always takes the batch that expires soonest. Expired batches are never issued.'],
    ['anchor' => 'stocks.filters', 'title' => 'Filter and sort', 'description' => 'Narrow by category or expiry window, or find the batches expiring within 30 days. The list starts with the newest deliveries.'],
    ['anchor' => 'stocks.layout', 'title' => 'Cards or table', 'description' => 'Cards are the default. Switch to Table for a compact list of item, batch, remaining quantity, expiry, location and status. The app remembers your choice.', 'side' => 'left'],
]" />

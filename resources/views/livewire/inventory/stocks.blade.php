<flux:card variant="default">

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <flux:heading size="xl" level="1">Inventory Stock</flux:heading>
            <flux:text class="mt-1">Browse every received batch and its remaining quantity.</flux:text>
        </div>

        {{-- Cards stay the default; the choice is saved in a cookie by the component --}}
        <flux:radio.group wire:model.live="layout" variant="segmented" size="sm" aria-label="View as" class="shrink-0">
            <flux:radio value="cards" icon="squares-2x2" label="Cards" />
            <flux:radio value="table" icon="table-cells" label="Table" />
        </flux:radio.group>
    </div>

    {{-- Toolbar: search + filters side by side --}}
    <div class="mb-6 space-y-3">
        <div class="flex flex-col gap-2 md:flex-row md:items-center">
            <div class="md:flex-1">
                <flux:input aria-label="Search stock" icon="magnifying-glass" size="sm" placeholder="Search item, category, batch, lot, ref, PO"
                    wire:model.live.debounce.500ms="search" />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <flux:select size="sm" class="w-full sm:w-48" wire:model.live="category" aria-label="Category">
                    <flux:select.option value="">All categories</flux:select.option>
                    @foreach ($this->categories as $id => $name)
                        <flux:select.option value="{{ $id }}">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select aria-label="Filter by expiry" size="sm" class="md:w-52" wire:model.live="expiry">
                    @foreach (\App\Livewire\Inventory\Stocks::EXPIRY_FILTERS as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                {{-- The table layout sorts from its column headers --}}
                @if ($layout !== 'table')
                    <flux:select aria-label="Sort by" size="sm" class="md:w-48" wire:model.live="sortBy">
                        @foreach ($this->sortOptions() as $key => $label)
                            <flux:select.option value="{{ $key }}">Sort: {{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:button size="sm" variant="ghost" wire:click="toggleSortDirection"
                        :icon="$sortDirection === 'asc' ? 'bars-arrow-up' : 'bars-arrow-down'"
                        :tooltip="$sortDirection === 'asc' ? 'Ascending' : 'Descending'" />
                @endif

                @if ($search !== '' || $expiry !== '' || $receipt !== null || $this->batch !== null || $this->item !== null || $category !== null)
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters"
                        tooltip="Clear filters" />
                @endif
            </div>
        </div>

        @if ($receipt !== null)
            <div class="flex flex-wrap items-center gap-2">
                <flux:text size="sm">Showing batches from receipt</flux:text>
                <flux:badge size="sm" color="sky">
                    {{ $this->receiptFilter?->reference_number ?? 'Unknown receipt' }}
                    @if ($this->receiptFilter?->supplier)
                        · {{ $this->receiptFilter->supplier->name }}
                    @endif
                    <flux:badge.close class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="clearReceipt" aria-label="Show all receipts" />
                </flux:badge>
            </div>
        @endif

        @if ($this->itemFilter !== null)
            <div class="flex flex-wrap items-center gap-2">
                <flux:text size="sm">Showing batches of</flux:text>
                <flux:badge size="sm" color="sky">
                    {{ $this->itemFilter->name }}
                    <flux:badge.close class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="clearItem" aria-label="Show all items" />
                </flux:badge>
            </div>
        @endif

        @if ($this->batch !== null)
            <div class="flex flex-wrap items-center gap-2">
                <flux:text size="sm">Showing batch</flux:text>
                <flux:badge size="sm" color="sky">
                    {{ $this->batchFilter?->batch_number ?? 'Unknown batch' }}
                    @if ($this->batchFilter?->inventoryItem)
                        · {{ $this->batchFilter->inventoryItem->name }}
                    @endif
                    <flux:badge.close class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="clearBatch" aria-label="Show all batches" />
                </flux:badge>
            </div>
        @endif

        @if ($expiry === 'custom')
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                <flux:text size="sm" class="text-zinc-500">Expires between</flux:text>
                <x-date-picker size="sm" class="sm:w-44" wire:model.live="expiryFrom" aria-label="Expires from" align="end" clearable />
                <flux:text size="sm" class="text-zinc-500">and</flux:text>
                <x-date-picker size="sm" class="sm:w-44" wire:model.live="expiryTo" aria-label="Expires to" align="end" clearable />
            </div>
        @endif
    </div>

    <x-result-count :total="$this->batches->total()" />

    @if ($layout === 'table')
        <div wire:loading.class="opacity-60">
            @if ($this->batches->isNotEmpty())
                <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
                <flux:table class="stack-table">
                    <flux:table.columns>
                        <flux:table.column sortable :sorted="$sortBy === 'item'" :aria-sort="$sortBy === 'item' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                            wire:click="sort('item')">
                            Item
                        </flux:table.column>
                        <flux:table.column sortable :sorted="$sortBy === 'batch_number'" :aria-sort="$sortBy === 'batch_number' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                            wire:click="sort('batch_number')">
                            Batch / lot
                        </flux:table.column>
                        <flux:table.column align="end" sortable :sorted="$sortBy === 'remaining'" :aria-sort="$sortBy === 'remaining' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                            wire:click="sort('remaining')">
                            Remaining
                        </flux:table.column>
                        <flux:table.column sortable :sorted="$sortBy === 'expiry'" :aria-sort="$sortBy === 'expiry' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                            wire:click="sort('expiry')">
                            Expiry
                        </flux:table.column>
                        <flux:table.column sortable :sorted="$sortBy === 'location'" :aria-sort="$sortBy === 'location' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                            wire:click="sort('location')">
                            Location
                        </flux:table.column>
                        <flux:table.column sortable :sorted="$sortBy === 'status'" :aria-sort="$sortBy === 'status' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                            wire:click="sort('status')">
                            Status
                        </flux:table.column>
                        <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($this->batches as $batch)
                            @php
                                $item = $batch->inventoryItem;

                                if ($batch->remaining_qty <= 0) {
                                    [$stateLabel, $stateColor] = ['Depleted', 'zinc'];
                                } elseif ($batch->expiration_date?->lt(today())) {
                                    [$stateLabel, $stateColor] = ['Expired', 'red'];
                                } elseif ($batch->expiration_date && $batch->expiration_date->lte(today()->addDays(30))) {
                                    [$stateLabel, $stateColor] = ['Expiring Soon', 'amber'];
                                } else {
                                    [$stateLabel, $stateColor] = ['In Stock', 'green'];
                                }
                            @endphp

                            <flux:table.row :key="'batch-row-'.$batch->id">
                                <flux:table.cell>
                                    <flux:text variant="strong" class="font-medium">
                                        @if ($item)
                                            <flux:link :href="route('inventory.items', ['open' => $item->id])" wire:navigate>{{ $item->name }}</flux:link>
                                        @else
                                            Unknown item
                                        @endif
                                    </flux:text>
                                    <flux:text size="sm">{{ $item?->item_code }}</flux:text>
                                </flux:table.cell>
                                <flux:table.cell>
                                    <flux:text variant="strong" class="font-medium">{{ $batch->batch_number }}</flux:text>
                                    @if (filled($batch->lot_number))
                                        <flux:text size="sm">Lot {{ $batch->lot_number }}</flux:text>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">
                                    {{ number_format($batch->remaining_qty) }} {{ $item?->unit }}
                                    <flux:text size="sm">of {{ number_format($batch->received_qty) }}</flux:text>
                                </flux:table.cell>
                                <flux:table.cell :class="$stateColor === 'red' ? 'text-red-600 dark:text-red-400' : ($stateColor === 'amber' ? 'text-amber-700 dark:text-amber-400' : '')">
                                    {{ $batch->expiration_date?->format('M d, Y') ?? '—' }}
                                </flux:table.cell>
                                <flux:table.cell>{{ $batch->storageLocation?->name ?? '—' }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$stateColor">{{ $stateLabel }}</flux:badge>
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    <flux:button size="xs" variant="ghost" icon="adjustments-horizontal" wire:navigate
                                        :href="route('inventory.adjustments', ['batch' => $batch->id] + ($stateLabel === 'Expired' ? ['adjust_type' => 'expiry_write_off'] : []))"
                                        aria-label="Adjust batch {{ $batch->batch_number }}">
                                        Adjust
                                    </flux:button>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @else
                <div class="flex flex-col items-center justify-center gap-2 py-12 text-center">
                    <flux:icon name="inbox" variant="outline" class="size-8 text-zinc-400" />
                    <flux:heading size="sm">No batches found</flux:heading>
                    <flux:text size="sm" class="text-zinc-500">Try a different search or filter.</flux:text>
                </div>
            @endif
        </div>
    @else
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3" wire:loading.class="opacity-60">
        @forelse ($this->batches as $batch)
            @php
                $item = $batch->inventoryItem;
                $receipt = $batch->stockReceipt;
                $pct = $batch->received_qty > 0
                    ? (int) round($batch->remaining_qty / $batch->received_qty * 100)
                    : 0;

                if ($batch->remaining_qty <= 0) {
                    [$stateLabel, $stateColor] = ['Depleted', 'zinc'];
                } elseif ($batch->expiration_date?->lt(today())) {
                    [$stateLabel, $stateColor] = ['Expired', 'red'];
                } elseif ($batch->expiration_date && $batch->expiration_date->lte(today()->addDays(30))) {
                    [$stateLabel, $stateColor] = ['Expiring Soon', 'amber'];
                } else {
                    [$stateLabel, $stateColor] = ['In Stock', 'green'];
                }
            @endphp

            @php
                $identifiers = [
                    'Batch No.' => $batch->batch_number,
                    'Lot No.' => $batch->lot_number,
                    'Reference No.' => $receipt?->reference_number,
                    'PO No.' => $receipt?->purchase_order_number,
                ];

                $details = [
                    'Supplier' => [$receipt?->supplier?->name, null],
                    'Location' => [$batch->storageLocation?->name, null],
                    'Received' => [$batch->received_at?->format('M d, Y'), null],
                    'Unit cost' => [number_format((float) $batch->unit_cost, 2), null],
                    'Manufactured' => [$batch->manufactured_date?->format('M d, Y'), null],
                    'Expiration' => [
                        $batch->expiration_date?->format('M d, Y'),
                        in_array($stateColor, ['red', 'amber'], true) ? $stateColor : null,
                    ],
                ];
            @endphp

            <flux:card size="sm" wire:key="batch-{{ $batch->id }}" class="flex flex-col gap-4">

                {{-- Header --}}
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <flux:text size="sm">{{ $item?->item_code }}</flux:text>
                        <flux:heading class="truncate">
                            @if ($item)
                                <flux:link :href="route('inventory.items', ['open' => $item->id])" wire:navigate>{{ $item->name }}</flux:link>
                            @else
                                Unknown item
                            @endif
                        </flux:heading>
                        @if ($item?->inventoryCategory->isNotEmpty())
                            <div class="mt-1 flex flex-wrap gap-1">
                                @foreach ($item->inventoryCategory as $itemCategory)
                                    <flux:badge size="sm" color="zinc" wire:key="batch-{{ $batch->id }}-cat-{{ $itemCategory->id }}">{{ $itemCategory->name }}</flux:badge>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <flux:badge size="sm" :color="$stateColor">{{ $stateLabel }}</flux:badge>
                        @if ($receipt?->is_donation)
                            <flux:badge size="sm" color="sky">Donated</flux:badge>
                        @endif
                    </div>
                </div>

                {{-- Quantity --}}
                <div class="space-y-2">
                    <div class="flex items-baseline justify-between gap-2">
                        <flux:heading size="xl">
                            {{ number_format($batch->remaining_qty) }}
                            <flux:text inline>{{ $item?->unit }}</flux:text>
                        </flux:heading>
                        <flux:text size="sm">of {{ number_format($batch->received_qty) }} received</flux:text>
                    </div>
                    <flux:progress :value="$pct" :color="$pct > 25 ? 'emerald' : 'amber'" />
                </div>

                {{-- Identifiers --}}
                <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                    @foreach ($identifiers as $label => $value)
                        <div class="min-w-0">
                            <flux:text size="sm">{{ $label }}</flux:text>
                            <flux:text variant="strong" class="font-medium break-all">
                                @if ($label === 'Reference No.' && $receipt)
                                    <flux:link :href="route('inventory.receiving', ['open' => $receipt->id])" wire:navigate>{{ $value }}</flux:link>
                                @else
                                    {{ $value ?? '—' }}
                                @endif
                            </flux:text>
                        </div>
                    @endforeach
                </div>

                <flux:separator variant="subtle" />

                {{-- Details --}}
                <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                    @foreach ($details as $label => [$value, $color])
                        <div class="min-w-0">
                            <flux:text size="sm">{{ $label }}</flux:text>
                            <flux:text :variant="$color ? null : 'strong'" :color="$color" class="truncate">
                                {{ $value ?? '—' }}
                            </flux:text>
                        </div>
                    @endforeach
                </div>

                <div class="mt-auto flex justify-end">
                    <flux:button size="xs" variant="ghost" icon="adjustments-horizontal" wire:navigate
                        :href="route('inventory.adjustments', ['batch' => $batch->id] + ($stateLabel === 'Expired' ? ['adjust_type' => 'expiry_write_off'] : []))"
                        aria-label="Adjust batch {{ $batch->batch_number }}">
                        Adjust
                    </flux:button>
                </div>
            </flux:card>
        @empty
            <div class="col-span-full flex flex-col items-center justify-center gap-2 py-12 text-center">
                <flux:icon name="inbox" variant="outline" class="size-8 text-zinc-400" />
                <flux:heading size="sm">No batches found</flux:heading>
                <flux:text size="sm" class="text-zinc-500">
                    {{ $search !== '' || $expiry !== '' || $receipt !== null || $this->batch !== null || $this->item !== null || $category !== null ? 'Try a different search or filter.' : 'Received stock will appear here.' }}
                </flux:text>
            </div>
        @endforelse
    </div>
    @endif

    <div class="mt-6">
        <flux:pagination :paginator="$this->batches" />
    </div>
</flux:card>

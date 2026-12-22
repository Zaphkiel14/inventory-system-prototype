<flux:card variant="default">
    @php
        $summary = $this->summary;
        $locationGroups = $this->locationOptions;
        $locationName = $location !== ''
            ? collect($locationGroups)->map(fn ($group) => $group['options'][$location] ?? null)->filter()->first()
            : null;
        $locationName = $locationName !== null ? preg_replace('/^(— )+/u', '', $locationName) : null;
    @endphp

    <div class="mb-4 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <flux:heading size="xl" level="1">Property Register</flux:heading>
            <flux:text class="mt-1">
                Every item on a finalized <x-term-tip term="ICS" /> or <x-term-tip term="PAR" />, with who is accountable for it and where it is kept.
            </flux:text>
        </div>

        <x-export-menu :disabled="$this->lines->total() === 0" />
    </div>

    {{-- Filters --}}
    <div class="mb-4 space-y-2">
        <div class="grid gap-2 md:grid-cols-2">
            <x-searchable-select wire:model.live="accountable" aria-label="Accountable person"
                placeholder="All accountable persons" :options="$this->accountableOptions" />

            <flux:input aria-label="Search the property register" icon="magnifying-glass"
                placeholder="Search item, property no., serial, document no., person"
                wire:model.live.debounce.500ms="search" />
        </div>

        <div class="grid gap-2 sm:grid-cols-3">
            <flux:select wire:model.live="type" aria-label="Document type">
                <flux:select.option value="">All document types</flux:select.option>
                @foreach ($this->typeOptions as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <x-searchable-grouped-select wire:model.live="location" aria-label="Location"
                placeholder="All locations" :groups="$locationGroups" />

            <flux:select wire:model.live="status" aria-label="Status">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach ($this->statusOptions as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        {{-- The two searchable pickers have no blank entry, so they're cleared from here --}}
        @if ($accountable !== '' || $location !== '')
            <div class="flex flex-wrap items-center gap-2">
                @if ($accountable !== '')
                    <flux:badge size="sm" color="sky" icon="user">
                        {{ $accountable }}
                        <flux:badge.close wire:click="clearAccountable" aria-label="Show all accountable persons" />
                    </flux:badge>
                @endif

                @if ($location !== '')
                    <flux:badge size="sm" color="sky" icon="map-pin">
                        {{ $locationName ?? 'Selected location' }}
                        <flux:badge.close wire:click="$set('location', '')" aria-label="Show all locations" />
                    </flux:badge>
                @endif
            </div>
        @endif
    </div>

    {{-- Summary of everything matching the filters, not just this page --}}
    <flux:card size="sm" class="mb-4" aria-live="polite">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div class="min-w-0">
                @if (filled($summary['name']))
                    <flux:heading size="lg" class="break-words">{{ $summary['name'] }}</flux:heading>
                    <flux:text>{{ $summary['position'] ?: 'No position recorded' }}</flux:text>
                @else
                    <flux:heading size="lg">All accountable persons</flux:heading>
                    <flux:text>Totals for the items matching the filters.</flux:text>
                @endif
            </div>

            <dl class="flex flex-wrap gap-x-10 gap-y-3 md:shrink-0 md:flex-nowrap">
                <div>
                    <dt><flux:text size="sm">Items</flux:text></dt>
                    <dd class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ number_format($summary['count']) }}</dd>
                </div>
                <div>
                    <dt><flux:text size="sm">Quantity</flux:text></dt>
                    <dd class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ number_format($summary['qty']) }}</dd>
                </div>
                <div class="min-w-0">
                    <dt><flux:text size="sm">Total cost</flux:text></dt>
                    <dd class="text-lg font-semibold tabular-nums whitespace-nowrap text-zinc-800 dark:text-white">₱{{ number_format((float) $summary['total_cost'], 2) }}</dd>
                </div>
            </dl>
        </div>
    </flux:card>

    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
    <x-result-count :total="$this->lines->total()" />
    <flux:table :paginate="$this->lines" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60"
        wire:target="search,accountable,type,location,status,sort,clearAccountable,gotoPage,nextPage,previousPage,setPage">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'property_number'" :aria-sort="$sortBy === 'property_number' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('property_number')">
                Property No.
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'item_name'" :aria-sort="$sortBy === 'item_name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('item_name')">
                Item
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'document_date'" :aria-sort="$sortBy === 'document_date' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('document_date')">
                Document
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'to_name'" :aria-sort="$sortBy === 'to_name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('to_name')">
                Accountable Person
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'location'" :aria-sort="$sortBy === 'location' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('location')">
                Location
            </flux:table.column>
            <flux:table.column align="end">Qty / Unit</flux:table.column>
            <flux:table.column align="end">Unit cost</flux:table.column>
            <flux:table.column align="end" sortable :sorted="$sortBy === 'total'" :aria-sort="$sortBy === 'total' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('total')">
                Total
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'status'" :aria-sort="$sortBy === 'status' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('status')">
                Status
            </flux:table.column>
            <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->lines as $line)
                @php
                    $details = collect([
                        $line->brand,
                        $line->model,
                        filled($line->serial_number) ? 'SN '.$line->serial_number : null,
                    ])->filter()->implode(' · ');
                @endphp

                <flux:table.row :key="'line-'.$line->id">
                    <flux:table.cell class="whitespace-nowrap font-mono">{{ $line->property_number ?: '—' }}</flux:table.cell>

                    <flux:table.cell variant="strong" class="min-w-48 max-w-72 whitespace-normal">
                        {{ $line->item_name }}
                        @if ($details !== '')
                            <flux:text size="sm" class="break-words font-normal">{{ $details }}</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="whitespace-nowrap">
                        @if ($line->ics_class)
                            <flux:badge size="sm" :color="$line->ics_class->color()">ICS {{ strtoupper($line->ics_class->value) }}</flux:badge>
                        @else
                            <flux:badge size="sm" :color="$line->doc_type->color()">{{ strtoupper($line->doc_type->value) }}</flux:badge>
                        @endif
                        <div class="mt-1 font-mono">{{ $line->document_number ?: '—' }}</div>
                        <flux:text size="sm">{{ $line->document_date?->format('M d, Y') }}</flux:text>
                    </flux:table.cell>

                    <flux:table.cell>
                        @if (filled($line->to_name))
                            <flux:link as="button" variant="ghost" :accent="false" class="text-start"
                                wire:click="$set('accountable', {{ \Illuminate\Support\Js::from($line->to_name) }})"
                                title="Show everything this person is accountable for">
                                {{ $line->to_name }}
                            </flux:link>
                        @else
                            —
                        @endif
                        @if (filled($line->to_position))
                            <flux:text size="sm" class="max-w-56 truncate" :title="$line->to_position">{{ $line->to_position }}</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="min-w-40 max-w-64 whitespace-normal">{{ $line->location_label ?? '—' }}</flux:table.cell>

                    <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">
                        {{ number_format((int) $line->quantity) }} {{ $line->unit }}
                    </flux:table.cell>
                    <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">₱{{ number_format((float) $line->unit_cost, 2) }}</flux:table.cell>
                    <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">₱{{ number_format((float) $line->total_cost, 2) }}</flux:table.cell>

                    <flux:table.cell>
                        @if ($line->doc_status)
                            <flux:badge size="sm" :color="$line->doc_status->color()">{{ $line->doc_status->label() }}</flux:badge>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell align="end" class="whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                            @if (filled($line->document_number))
                                <flux:tooltip content="Print {{ $line->document_number }}">
                                    <flux:button size="xs" variant="ghost" icon="printer" target="_blank"
                                        :href="route('property-management.documents.pdf', $line->property_document_id)"
                                        aria-label="Print {{ $line->document_number }}" />
                                </flux:tooltip>
                            @endif

                            <flux:button size="xs" variant="ghost" icon="pencil-square"
                                wire:click="openDocument({{ (int) $line->property_document_id }})"
                                aria-label="Open {{ $line->document_number }} for {{ $line->item_name }}">
                                Open
                            </flux:button>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="10">
                        <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                            <flux:icon name="archive-box" variant="outline" class="size-8 text-zinc-400" />
                            <flux:heading size="sm">No property found</flux:heading>
                            <flux:text size="sm">
                                Try a different search or filter. Items appear here once their ICS or PAR is finalized.
                            </flux:text>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <livewire:property-management.property-document-editor />
</flux:card>

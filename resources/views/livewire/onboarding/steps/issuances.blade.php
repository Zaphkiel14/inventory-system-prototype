{{-- Replica of livewire/requisitions/issuances.blade.php (list) plus a read-only preview of the release modal:
     the FEFO pick and the property unit serials. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
@php
    $first = ($demo['rows'] ?? [])[0] ?? [];
    $picksByItem = collect($demo['picks'] ?? [])->groupBy('item');
@endphp

<div class="space-y-6">
    <flux:card variant="default">
        <div class="mb-4">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="2">Requisition Issuance</flux:heading>
                <flux:badge size="sm" color="sky">1 to release</flux:badge>
            </div>
            <flux:text class="mt-1">
                Release approved quantities. Stock is drawn from batches automatically — FEFO for items with an expiry date, FIFO for everything else.
            </flux:text>
        </div>

        <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
            <div class="md:flex-1">
                <flux:input aria-label="Search requests and issuances" icon="magnifying-glass" size="sm"
                    placeholder="Search request no., issuance no., purpose, item, requester, receiver" />
            </div>
            <flux:select aria-label="Filter by status" size="sm" class="md:w-48">
                <flux:select.option value="releasable" selected>Ready to release</flux:select.option>
                @foreach ([\App\Enums\RequisitionStatus::Approved, \App\Enums\RequisitionStatus::PartiallyIssued, \App\Enums\RequisitionStatus::Issued] as $option)
                    <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                @endforeach
                <flux:select.option value="">All</flux:select.option>
            </flux:select>
        </div>

        <flux:table data-tour="issuances.table">
            <flux:table.columns>
                <flux:table.column>Request No.</flux:table.column>
                <flux:table.column>Requested By</flux:table.column>
                <flux:table.column>Approved</flux:table.column>
                <flux:table.column>Purpose</flux:table.column>
                <flux:table.column align="end">Items</flux:table.column>
                <flux:table.column align="end">Approved Qty</flux:table.column>
                <flux:table.column align="end">Released</flux:table.column>
                <flux:table.column align="end">Outstanding</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['rows'] ?? [] as $row)
                    <flux:table.row :key="'demo-issuance-'.$loop->index">
                        <flux:table.cell variant="strong" class="whitespace-nowrap font-medium">{{ $row['request_number'] ?? '' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['requested_by'] ?? '' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $row['approved_at'] ?? '' }}</flux:table.cell>
                        <flux:table.cell class="max-w-56">
                            <flux:text class="truncate">{{ $row['purpose'] ?? '' }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ $row['items'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $row['approved_qty'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $row['released'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end" variant="strong">{{ $row['outstanding'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'">{{ $row['status_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap">
                            <flux:button type="button" size="xs" variant="ghost" icon="printer" aria-label="Print RIS" />
                            <flux:button type="button" size="xs" variant="primary" icon="truck"
                                :data-tour="$loop->first ? 'issuances.release' : null">Release</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Preview of the release modal, laid flat so the tour can walk through it --}}
    <flux:card class="space-y-6">
        <div>
            <flux:text size="sm">Releasing</flux:text>
            <flux:heading size="lg">{{ $first['request_number'] ?? '' }}</flux:heading>
        </div>

        <flux:table data-tour="issuances.picks">
            <flux:table.columns>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column align="end" class="w-36">Release Now</flux:table.column>
                <flux:table.column>Drawn From</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($picksByItem as $item => $picks)
                    <flux:table.row :key="'demo-pick-'.$loop->index">
                        <flux:table.cell class="min-w-40 whitespace-normal">
                            <flux:text variant="strong" class="font-medium">{{ $item }}</flux:text>
                            <flux:text size="sm">{{ $picks->first()['unit'] ?? '' }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:input size="sm" class:input="text-end" :value="$picks->sum('qty')" readonly
                                aria-label="Quantity to release" />
                        </flux:table.cell>
                        <flux:table.cell class="min-w-44 whitespace-normal">
                            <div class="space-y-1">
                                @foreach ($picks as $pick)
                                    <flux:text size="sm">
                                        <flux:text inline size="sm" variant="strong">{{ $pick['qty'] ?? 0 }}</flux:text>
                                        from {{ $pick['batch_number'] ?? '—' }}
                                        @if (! empty($pick['expiration_date']))
                                            · exp {{ $pick['expiration_date'] }}
                                        @endif
                                    </flux:text>
                                @endforeach
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        @if (! empty($demo['units']))
            <div class="space-y-3" data-tour="issuances.units">
                <flux:heading>Property units</flux:heading>
                @foreach ($demo['units'] as $unit)
                    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_repeat(3,minmax(0,1fr))_auto] sm:items-end">
                        <div class="min-w-0">
                            <flux:text size="sm">Unit {{ $loop->iteration }}</flux:text>
                            <flux:text variant="strong" class="truncate">{{ $unit['item'] ?? '' }}</flux:text>
                        </div>
                        <flux:input label="Brand" size="sm" :value="$unit['brand'] ?? ''" readonly />
                        <flux:input label="Model" size="sm" :value="$unit['model'] ?? ''" readonly />
                        <flux:input label="Serial No." size="sm" class:input="font-mono" :value="$unit['serial_number'] ?? ''" readonly />
                        <div class="flex items-center gap-2 sm:pb-1.5">
                            @if (! empty($unit['class_label']))
                                <flux:badge size="sm" :color="$unit['class_color'] ?? 'zinc'">{{ $unit['class_label'] }}</flux:badge>
                            @endif
                            <flux:text size="sm" class="tabular-nums">{{ $unit['unit_cost'] ?? '' }}</flux:text>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="flex justify-end gap-2">
            <flux:button type="button" variant="ghost">Cancel</flux:button>
            <flux:button type="button" variant="primary" icon="truck" data-tour="issuances.confirm">Release</flux:button>
        </div>
    </flux:card>
</div>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'issuances.release', 'title' => 'Release approved stock', 'description' => 'Approved requests wait here. Release opens the issuance form for the outstanding quantities.', 'side' => 'left'],
    ['anchor' => 'issuances.picks', 'title' => 'Batches are picked for you', 'description' => 'Items that expire are drawn FEFO, earliest expiry first. Others go FIFO. If any line is short, nothing is released.', 'side' => 'top'],
    ['anchor' => 'issuances.units', 'title' => 'Serials for property', 'description' => 'Each property unit needs a brand, model and serial. Its cost and class come from the batch it was drawn from.', 'side' => 'top'],
    ['anchor' => 'issuances.confirm', 'title' => 'Only issuance moves stock', 'description' => 'Releasing deducts the batches and writes the ledger. A request can be released over several partial issuances.', 'side' => 'top', 'align' => 'end'],
]" />

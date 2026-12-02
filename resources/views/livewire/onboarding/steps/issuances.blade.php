{{-- Replica of livewire/requisitions/issuances.blade.php (list) plus its release modal (the FEFO pick and the
     property unit serials) as a demo <flux:modal>. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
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
                                :data-tour="$loop->first ? 'issuances.release' : null"
                                x-on:click="$flux.modal('demo-release').show()">Release</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

{{-- Replica of the release modal (livewire/requisitions/issuances.blade.php, "release-request") for an approved request.
     Opened by Release or by the tour. No <form>, no submit: fields are read-only and Release Items is inert. --}}
<flux:modal name="demo-release" class="w-[1100px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg">{{ $first['request_number'] ?? '' }}</flux:heading>
                <flux:badge size="sm" :color="$first['status_color'] ?? 'zinc'">{{ $first['status_label'] ?? '' }}</flux:badge>
            </div>
            <flux:text class="mt-1">
                Requested by {{ $first['requested_by'] ?? '—' }} · Approved on {{ $first['approved_at'] ?? '—' }}
            </flux:text>
        </div>

        <div>
            <flux:text size="sm">Purpose</flux:text>
            <flux:text variant="strong">{{ $first['purpose'] ?? '' }}</flux:text>
        </div>

        <div data-tour="issuances.picks">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Item</flux:table.column>
                    <flux:table.column align="end">Requested</flux:table.column>
                    <flux:table.column align="end">Approved</flux:table.column>
                    <flux:table.column align="end">Released</flux:table.column>
                    <flux:table.column align="end">Outstanding</flux:table.column>
                    <flux:table.column align="end">On Hand</flux:table.column>
                    <flux:table.column align="end" class="w-36">Release Now</flux:table.column>
                    <flux:table.column>Drawn From</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($demo['lines'] ?? [] as $line)
                        @php $picks = $picksByItem->get($line['item'] ?? '', collect()); @endphp

                        <flux:table.row :key="'demo-release-line-'.$loop->index">
                            <flux:table.cell class="min-w-40 whitespace-normal">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <flux:text variant="strong" class="font-medium">{{ $line['item'] ?? '—' }}</flux:text>
                                    <flux:badge size="sm" color="zinc">{{ $line['method'] ?? '' }}</flux:badge>
                                </div>
                                <flux:text size="sm">{{ $line['item_code'] ?? '' }} · {{ $line['unit'] ?? '' }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ $line['requested'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $line['approved'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $line['released'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end" variant="strong">{{ $line['outstanding'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($line['on_hand'] ?? 0) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:input size="sm" :value="$line['outstanding'] ?? 0" readonly
                                    aria-label="Quantity to release" />
                            </flux:table.cell>
                            <flux:table.cell class="min-w-44 whitespace-normal">
                                <div class="space-y-1">
                                    @forelse ($picks as $pick)
                                        <flux:text size="sm">
                                            <flux:text inline size="sm" variant="strong">{{ $pick['qty'] ?? 0 }}</flux:text>
                                            from {{ $pick['batch_number'] ?? '—' }}
                                            @if (! empty($pick['expiration_date']) && $pick['expiration_date'] !== '—')
                                                · exp {{ $pick['expiration_date'] }}
                                            @endif
                                        </flux:text>
                                    @empty
                                        <flux:text inline size="sm">—</flux:text>
                                    @endforelse
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>

        <div class="space-y-3">
            <div>
                <flux:heading>Line details</flux:heading>
                <flux:text size="sm">
                    RIS remarks for each line. Property items also need the brand, model and serial of
                    each unit; these go on the ICS or PAR.
                </flux:text>
            </div>

            @foreach ($demo['lines'] ?? [] as $line)
                @php $lineUnits = collect($demo['units'] ?? [])->where('item', $line['item'] ?? null)->values(); @endphp

                <div class="min-w-0 space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-white/10"
                    @if ($lineUnits->isNotEmpty()) data-tour="issuances.units" @endif>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:text variant="strong" class="font-medium">{{ $line['item'] ?? '—' }}</flux:text>
                        @if ($lineUnits->isNotEmpty())
                            <flux:badge size="sm" color="zinc">
                                {{ $lineUnits->count() }} {{ \Illuminate\Support\Str::plural('unit', $lineUnits->count()) }} to release
                            </flux:badge>
                        @endif
                    </div>

                    <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                        <flux:label class="shrink-0">RIS Remarks</flux:label>
                        <flux:input size="sm" class="sm:max-w-md" placeholder="Optional" readonly aria-label="RIS remarks" />
                    </div>

                    @if ($lineUnits->isNotEmpty())
                        <div class="space-y-2">
                            @foreach ($lineUnits as $unit)
                                <div class="space-y-2 rounded-md bg-zinc-50 p-3 dark:bg-white/5">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <flux:text size="sm" variant="strong">Unit {{ $loop->iteration }}</flux:text>
                                        <flux:text size="sm" class="tabular-nums">{{ $unit['unit_cost'] ?? '' }}</flux:text>
                                        @if (! empty($unit['class_label']))
                                            <flux:badge size="sm" :color="$unit['class_color'] ?? 'zinc'">{{ $unit['class_label'] }}</flux:badge>
                                        @endif
                                    </div>

                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                        <flux:input size="sm" placeholder="Brand" :value="$unit['brand'] ?? ''" readonly aria-label="Brand" />
                                        <flux:input size="sm" placeholder="Model" :value="$unit['model'] ?? ''" readonly aria-label="Model" />
                                        <flux:input size="sm" placeholder="Serial no." class:input="font-mono" :value="$unit['serial_number'] ?? ''" readonly aria-label="Serial number" />
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
            <flux:input label="Received By" placeholder="Person collecting the items" readonly />
            <flux:input label="Released By" value="You" readonly
                description:trailing="Recorded as the signed-in user." field:class="order-1 sm:order-none" />
            <flux:input label="Received By Designation" placeholder="e.g. Nurse III" readonly />
            <flux:input label="Released By Designation" placeholder="e.g. Supply Officer II" readonly field:class="order-2 sm:order-none" />
        </div>

        <flux:textarea label="Remarks" rows="2" placeholder="Optional" readonly />

        <flux:separator variant="subtle" />

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button type="button" variant="ghost">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="button" variant="primary" icon="truck" data-tour="issuances.confirm">Release Items</flux:button>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'issuances.release', 'title' => 'Release approved stock', 'description' => 'Approved requests wait here. Release opens the issuance form for the outstanding quantities.', 'side' => 'left'],
    ['anchor' => 'issuances.picks', 'title' => 'Batches are picked for you', 'description' => 'Items that expire are drawn FEFO, earliest expiry first. Others go FIFO. If any line is short, nothing is released.', 'side' => 'top', 'modal' => 'demo-release'],
    ['anchor' => 'issuances.units', 'title' => 'Serials for property', 'description' => 'Each property unit needs a brand, model and serial. Its cost and class come from the batch it was drawn from.', 'side' => 'top', 'modal' => 'demo-release'],
    ['anchor' => 'issuances.confirm', 'title' => 'Only issuance moves stock', 'description' => 'Releasing deducts the batches and writes the ledger. A request can be released over several partial issuances.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-release'],
]" />

{{-- The Requisitions page with an approved request, plus the request window on its release panel (the FEFO
     pick and the property unit serials) as a demo <flux:modal>. Fed by $demo. Read-only: no wire: actions. --}}
@php
    $row = (($demo['rows'] ?? [])[0] ?? []) + (\App\Support\Onboarding\DemoScenario::requests()['rows'][0] ?? []);
    $picksByItem = collect($demo['picks'] ?? [])->groupBy('item');
@endphp

<div class="space-y-6">
    @include('livewire.onboarding.partials.requisition-list', [
        'row' => $row,
        'status' => \App\Enums\RequisitionStatus::Approved,
        'modal' => 'demo-release',
        'anchors' => ['table' => 'issuances.table', 'action' => 'issuances.release'],
    ])
</div>

{{-- Opened by Release or by the tour. No <form>, no submit: fields are read-only and every button is inert. --}}
<flux:modal name="demo-release" class="w-[1100px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        @include('livewire.onboarding.partials.requisition-header', ['row' => $row])

        <flux:callout icon="check-circle" color="sky">
            <flux:callout.heading>Approved on {{ $row['approved_at'] ?? '—' }}</flux:callout.heading>
        </flux:callout>

        <div data-tour="issuances.picks">
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Item</flux:table.column>
                    <flux:table.column align="end">Requested</flux:table.column>
                    <flux:table.column align="end">Approved</flux:table.column>
                    <flux:table.column align="end">Released</flux:table.column>
                    <flux:table.column align="end"><span class="inline-flex items-center gap-1">Outstanding <x-requisition-figure-hint figure="outstanding" /></span></flux:table.column>
                    <flux:table.column align="end"><span class="inline-flex items-center gap-1">On Hand <x-requisition-figure-hint figure="on-hand" /></span></flux:table.column>
                    <flux:table.column align="end" class="w-36">Release Now</flux:table.column>
                    <flux:table.column><span class="inline-flex items-center gap-1">Drawn From <x-requisition-figure-hint figure="drawn-from" /></span></flux:table.column>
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

        <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
            <flux:input label="Received By" placeholder="Person collecting the items" readonly aria-required="true" />
            <flux:field class="order-1 sm:order-none">
                <x-field-label label="Released By"
                    hint="Recorded as the signed-in user." />
                <flux:input value="You" readonly />
            </flux:field>
            <flux:input label="Received By Designation" placeholder="e.g. Nurse III" readonly />
            <flux:input label="Released By Designation" placeholder="e.g. Supply Officer II" readonly field:class="order-2 sm:order-none" />
        </div>

        <flux:textarea label="Remarks" rows="2" placeholder="Optional" readonly />

        <flux:separator variant="subtle" />

        <div class="flex flex-wrap items-center justify-end gap-2">
            <flux:button type="button" variant="ghost" icon="archive-box-x-mark" class="me-auto text-red-600! dark:text-red-400!"
                data-tour="issuances.close">
                Close remaining balance
            </flux:button>
            <flux:modal.close>
                <flux:button type="button" variant="ghost">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="button" variant="primary" icon="truck" data-tour="issuances.confirm">Release items</flux:button>
        </div>

        <div class="space-y-2" data-tour="issuances.related">
            <flux:heading>Related records</flux:heading>
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                <flux:text size="sm" class="w-24 shrink-0">History</flux:text>
                <flux:link as="button" type="button" class="text-sm">Audit log entries</flux:link>
            </div>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'issuances.release', 'title' => 'Release approved stock', 'description' => 'Approved requests stay under Needs action. Release opens the same window on its issuance form.', 'side' => 'left'],
    ['anchor' => 'issuances.picks', 'title' => 'Batches are picked for you', 'description' => 'Items that expire are drawn FEFO, earliest expiry first. Others go FIFO. If any line is short, nothing is released.', 'side' => 'top', 'modal' => 'demo-release'],
    ['anchor' => 'issuances.units', 'title' => 'Serials for property', 'description' => 'Each property unit needs a brand, model and serial. Its cost and class come from the batch it was drawn from.', 'side' => 'top', 'modal' => 'demo-release'],
    ['anchor' => 'issuances.confirm', 'title' => 'Only issuance moves stock', 'description' => 'Releasing deducts the batches and writes the ledger. A request can be released over several partial issuances.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-release'],
    ['anchor' => 'issuances.close', 'title' => 'Close the balance', 'description' => 'If the rest will never be released, close it with a reason. It goes back to free stock and nothing is issued.', 'side' => 'top', 'modal' => 'demo-release'],
    ['anchor' => 'issuances.related', 'title' => 'Related records', 'description' => 'The window links to the audit history, and once stock is released, to each issuance and its ICS or PAR.', 'side' => 'top', 'modal' => 'demo-release'],
]" />

{{-- Release an Approved or Partially Issued request. Expects the releasing computed to be set. --}}
@php $releasing = $this->releasing; @endphp

<div class="space-y-6" wire:key="release-panel-{{ $releasing->id }}" data-focus-first-invalid="confirmRelease">
    {{-- Lines --}}
    <flux:table class="stack-table">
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
            @foreach ($releasing->items as $line)
                @php
                    $item = $line->inventoryItem;
                    $plan = $this->preview[$line->id] ?? null;
                @endphp

                <flux:table.row :key="'release-line-'.$line->id">
                    <flux:table.cell class="min-w-40 whitespace-normal">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <flux:text variant="strong" class="font-medium">{{ $item?->name ?? '—' }}</flux:text>
                            @if ($item)
                                <flux:badge size="sm" color="zinc">{{ \App\Services\Inventory\BatchAllocator::methodFor($item) }}</flux:badge>
                            @endif
                        </div>
                        <flux:text size="sm">{{ $item?->item_code }} · {{ $item?->unit }}</flux:text>
                    </flux:table.cell>

                    <flux:table.cell align="end">{{ number_format($line->requested_qty) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ number_format((int) $line->approved_qty) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ number_format($line->released_qty) }}</flux:table.cell>
                    <flux:table.cell align="end" variant="strong">
                        {{ number_format($line->outstanding_qty) }}
                        <x-requisition-figure-hint figure="outstanding" :item="$item?->name" class="align-middle md:hidden" />
                    </flux:table.cell>

                    @php $onHand = $this->onHand[$line->inventory_item_id] ?? 0; @endphp

                    <flux:table.cell align="end">
                        <flux:text inline :color="$onHand < $line->outstanding_qty ? 'amber' : null">
                            {{ number_format($onHand) }}
                        </flux:text>
                        <x-requisition-figure-hint figure="on-hand" :item="$item?->name" class="align-middle md:hidden" />
                    </flux:table.cell>

                    <flux:table.cell align="end">
                        @if ($line->outstanding_qty > 0)
                            <flux:input type="number" size="sm" min="0"
                                max="{{ min($line->outstanding_qty, $onHand) }}"
                                wire:model.live.debounce.400ms="releaseForm.release.{{ $line->id }}"
                                aria-label="Quantity to release for {{ $item?->name }}" aria-required="true" />
                        @else
                            <flux:text inline size="sm">Complete</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="min-w-44 whitespace-normal">
                        <x-requisition-figure-hint figure="drawn-from" :item="$item?->name" class="float-end md:hidden" />
                        @if ($plan)
                            <div class="space-y-1">
                                @foreach ($plan['allocations'] as $allocation)
                                    <flux:text size="sm">
                                        <flux:text inline size="sm" variant="strong">{{ number_format($allocation['quantity']) }}</flux:text>
                                        from {{ $allocation['batch']->batch_number ?? '—' }}
                                        @if ($allocation['batch']->expiration_date)
                                            · exp {{ $allocation['batch']->expiration_date->format('M d, Y') }}
                                        @endif
                                    </flux:text>
                                @endforeach

                                @if ($plan['shortfall'] > 0)
                                    <flux:text size="sm" color="red" wire:transition>
                                        Short by {{ number_format($plan['shortfall']) }}
                                    </flux:text>
                                @endif
                            </div>
                        @else
                            <flux:text inline size="sm">—</flux:text>
                        @endif
                    </flux:table.cell>
                </flux:table.row>

            @endforeach
        </flux:table.rows>
    </flux:table>

    {{-- Line details, outside the table so nothing here is forced onto one line:
         RIS remarks per line, then brand, model and serial per physical unit of property items --}}
    <div class="space-y-3">
        <div>
            <flux:heading>Line details</flux:heading>
            <flux:text size="sm">
                RIS remarks for each line. Property items also need the brand, model and serial of
                each unit; these go on the ICS or PAR.
            </flux:text>
        </div>

        @foreach ($releasing->items as $line)
            @php
                $item = $line->inventoryItem;
                $unitRows = $releaseForm->units[$line->id] ?? [];
                $lineError = $errors->first('releaseForm.units.'.$line->id);
            @endphp

            <div wire:key="release-units-{{ $line->id }}"
                class="min-w-0 space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:text variant="strong" class="font-medium">{{ $item?->name ?? '—' }}</flux:text>
                    @if ($unitRows !== [])
                        <flux:badge size="sm" color="zinc">
                            {{ count($unitRows) }} {{ \Illuminate\Support\Str::plural('unit', count($unitRows)) }} to release
                        </flux:badge>
                    @endif
                </div>

                <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                    <flux:label class="shrink-0">RIS Remarks</flux:label>
                    <flux:input size="sm" class="sm:max-w-md" wire:model="releaseForm.issue_remarks.{{ $line->id }}"
                        placeholder="Optional"
                        aria-label="RIS remarks for {{ $item?->name }}" />
                </div>

                @if ($lineError)
                    <flux:callout icon="exclamation-triangle" color="red">
                        <flux:callout.heading>{{ $item?->name }}: stock changed</flux:callout.heading>
                        <flux:callout.text>{{ $lineError }}</flux:callout.text>
                    </flux:callout>
                @endif

                @if ($unitRows !== [])
                    <div class="space-y-2">
                        @foreach ($unitRows as $i => $unit)
                            @php $class = \App\Enums\PropertyClass::tryFrom((string) ($unit['property_class'] ?? '')); @endphp

                            <div wire:key="unit-{{ $line->id }}-{{ $i }}"
                                class="space-y-2 rounded-md bg-zinc-50 p-3 dark:bg-white/5">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <flux:text size="sm" variant="strong">Unit {{ $i + 1 }}</flux:text>
                                    <flux:text size="sm" class="tabular-nums">
                                        ₱{{ number_format((float) ($unit['unit_cost'] ?? 0), 2) }}
                                    </flux:text>
                                    @if ($class)
                                        <flux:badge size="sm" :color="$class->color()">{{ $class->label() }}</flux:badge>
                                    @endif
                                </div>

                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <flux:input size="sm" placeholder="Brand"
                                        wire:model="releaseForm.units.{{ $line->id }}.{{ $i }}.brand"
                                        aria-label="Brand, unit {{ $i + 1 }} of {{ $item?->name }}" />

                                    <flux:input size="sm" placeholder="Model"
                                        wire:model="releaseForm.units.{{ $line->id }}.{{ $i }}.model"
                                        aria-label="Model, unit {{ $i + 1 }} of {{ $item?->name }}" />

                                    <flux:input size="sm" placeholder="Serial no." class:input="font-mono"
                                        wire:model="releaseForm.units.{{ $line->id }}.{{ $i }}.serial_number"
                                        aria-label="Serial number, unit {{ $i + 1 }} of {{ $item?->name }}" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @include('livewire.requisitions.partials.issuance-history', ['requisition' => $releasing, 'expanded' => false])

    <flux:error name="releaseForm.release" :deep="false" />

    {{-- Row by row on sm+ so the designations line up; received pair first on phones --}}
    <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
        <flux:input wire:model="releaseForm.received_by" label="Received By"
            placeholder="Person collecting the items" aria-required="true" />
        <flux:field class="order-1 sm:order-none">
            <x-field-label label="Released By" hint="Recorded as the signed-in user." />
            <flux:input :value="auth()->user()?->name" readonly />
        </flux:field>
        <flux:input wire:model="releaseForm.received_by_designation" label="Received By Designation"
            placeholder="e.g. Nurse III" />
        <flux:input wire:model="releaseForm.released_by_designation" label="Released By Designation"
            placeholder="e.g. Supply Officer II" field:class="order-2 sm:order-none" />
    </div>

    <flux:textarea wire:model="releaseForm.remarks" label="Remarks" rows="2" placeholder="Optional" />

    <flux:separator variant="subtle" />

    <div class="flex flex-wrap items-center justify-end gap-2">
        <flux:button variant="ghost" icon="archive-box-x-mark" class="me-auto text-red-600! dark:text-red-400!"
            wire:click="confirmClose({{ $releasing->id }})">
            Close remaining balance
        </flux:button>

        <flux:modal.close>
            <flux:button variant="ghost">Cancel</flux:button>
        </flux:modal.close>

        <flux:button variant="primary" icon="truck" wire:click="confirmRelease" data-focus-return="confirm-release">
            Release items
        </flux:button>
    </div>
</div>

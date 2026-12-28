<flux:modal name="create-adjustment" class="w-[720px] max-w-[95vw]" :dismissible="false" :escapable="false">
    <div class="space-y-6" data-focus-first-invalid="review save"
        x-on:adjustment-ready.window="$dispatch('confirm-action', {
            title: 'Record this adjustment?',
            message: $event.detail.message,
            confirmLabel: 'Record adjustment',
            cancelLabel: 'Go back',
            focusCancel: true,
            opener: $el.querySelector('button[type=submit]'),
            run: () => $wire.save(),
        })">

        <div>
            <flux:heading size="lg" level="2">New Stock Adjustment</flux:heading>
            <flux:text class="mt-1">
                Adjustments are permanent. To fix a mistake, record another adjustment.
            </flux:text>
        </div>

        <form wire:submit="review" class="space-y-6">

            <div class="space-y-4">
                <flux:select wire:model.live="form.type" label="Adjustment Type" placeholder="Select type" aria-required="true">
                    @foreach (\App\Enums\AdjustmentType::cases() as $type)
                        <flux:select.option value="{{ $type->value }}">{{ $type->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                @php $batchOptions = $this->batches; @endphp

                {{-- Full row: the search sits above the list it filters (server-side, newest 50) --}}
                <flux:field>
                    <flux:label>Batch</flux:label>

                    <div class="space-y-2">
                        <flux:input size="sm" icon="magnifying-glass" placeholder="Search batch, lot or item…"
                            aria-label="Search batches" wire:model.live.debounce.300ms="batchSearch" />

                        <flux:select wire:model.live="form.batch_id" aria-label="Batch" placeholder="Select batch"
                            :disabled="$batchOptions->isEmpty()" aria-required="true">
                            @foreach ($batchOptions as $batch)
                                <flux:select.option value="{{ $batch->id }}" wire:key="batch-option-{{ $batch->id }}">
                                    {{ $batch->batch_number ?? 'No batch no.' }} — {{ $batch->inventoryItem?->name }}
                                    ({{ number_format($batch->remaining_qty) }} left)
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>

                    <flux:error name="form.batch_id" />

                    @if ($batchOptions->isEmpty())
                        <flux:description>No batches match.</flux:description>
                    @elseif ($this->hasMoreBatches)
                        <flux:description>Showing the 50 newest matches — refine your search.</flux:description>
                    @endif
                </flux:field>
            </div>

            @if ($this->selectedBatch)
                <flux:callout icon="cube" variant="secondary">
                    <flux:callout.heading>{{ $this->selectedBatch->inventoryItem?->name }}</flux:callout.heading>
                    <flux:callout.text>
                        Batch {{ $this->selectedBatch->batch_number ?? '—' }}
                        · Lot {{ $this->selectedBatch->lot_number ?? '—' }}
                        · {{ number_format($this->selectedBatch->remaining_qty) }} of
                        {{ number_format($this->selectedBatch->received_qty) }}
                        {{ $this->selectedBatch->inventoryItem?->unit }} remaining
                        @if ($this->selectedBatch->expiration_date)
                            · Expires {{ $this->selectedBatch->expiration_date->format('M d, Y') }}
                        @endif
                    </flux:callout.text>
                </flux:callout>
            @endif

            <flux:input type="number" min="0" wire:model.live.debounce.300ms="form.quantity"
                :label="$form->adjustmentType()?->quantityLabel() ?? 'Quantity'" aria-required="true" />

            {{-- Previous / change / new preview --}}
            @if ($this->preview)
                @php [$previous, $change, $new] = $this->preview; @endphp

                <div class="grid grid-cols-3 gap-3">
                    <flux:card size="sm">
                        <flux:text size="sm">Previous Qty</flux:text>
                        <flux:heading size="lg">{{ number_format($previous) }}</flux:heading>
                    </flux:card>
                    <flux:card size="sm">
                        <flux:text size="sm">Change</flux:text>
                        <flux:heading size="lg">
                            <flux:text inline size="lg" :color="$change < 0 ? 'red' : ($change > 0 ? 'green' : null)">
                                {{ $change > 0 ? '+' : '' }}{{ number_format($change) }}
                            </flux:text>
                        </flux:heading>
                    </flux:card>
                    <flux:card size="sm">
                        <flux:text size="sm">New Qty</flux:text>
                        <flux:heading size="lg">
                            <flux:text inline size="lg" :color="$new < 0 ? 'red' : null" :variant="$new < 0 ? null : 'strong'">
                                {{ number_format($new) }}
                            </flux:text>
                        </flux:heading>
                    </flux:card>
                </div>
            @endif

            <flux:textarea wire:model="form.reason" label="Reason" rows="3"
                placeholder="Describe what happened, e.g. carton crushed during unloading" aria-required="true" />

            <div class="field-row grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.requested_by" label="Requested By" aria-required="true" />
                <flux:input wire:model="form.approved_by" label="Approved By" placeholder="Name of approver" aria-required="true" />
            </div>

            <flux:separator variant="subtle" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">
                    Record Adjustment
                </flux:button>
            </div>
        </form>
    </div>
</flux:modal>

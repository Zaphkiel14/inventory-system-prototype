@php
    $isFollowUp = $followUpOf !== null;
    $root = $isFollowUp ? $this->followUpRoot : null;
    $isPartial = ! $isFollowUp && $form->status === \App\Enums\ReceiptStatus::Partial->value;
@endphp

<flux:modal name="create-receiving" class="w-[1100px] max-w-[95vw]" :dismissible="false" :escapable="false" :closable="false">
    <div class="space-y-6" x-data="unsavedGuard('create-receiving')" data-focus-first-invalid="review save"
        x-on:receipt-ready.window="$dispatch('confirm-action', {
            title: 'Save this receipt?',
            message: $event.detail.message,
            confirmLabel: 'Save receipt',
            cancelLabel: 'Go back',
            focusCancel: true,
            opener: $el.querySelector('button[type=submit]'),
            run: () => $wire.save(),
        })">

        <div class="absolute top-0 end-0 mt-4 me-4">
            <flux:button variant="ghost" icon="x-mark" size="sm" type="button" aria-label="Close" x-on:click="tryClose()" />
        </div>

        <div class="pr-8">
            @if ($isFollowUp)
                <flux:heading size="lg" level="2">Receive Remaining Delivery</flux:heading>
                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                    <flux:text>{{ $root?->supplier?->name ?? '—' }}</flux:text>
                    <flux:text inline>&middot;</flux:text>
                    <flux:text>PO {{ $root?->purchase_order_number ?? '—' }}</flux:text>
                    @if ($root?->is_donation)
                        <flux:badge size="sm" color="sky">Donation</flux:badge>
                    @endif
                    <flux:text inline>&middot;</flux:text>
                    <flux:text>Follow-up to <span class="font-mono">{{ $root?->reference_number }}</span></flux:text>
                </div>
            @else
                <flux:heading size="lg" level="2">Receive Stock</flux:heading>
                <flux:text class="mt-1">
                    Record a delivery and the batches that came with it.
                </flux:text>
            @endif
        </div>

        <form wire:submit="review" class="space-y-6">

            @error('form.parent_receipt_id')
                <flux:callout variant="danger" icon="exclamation-triangle">
                    <flux:callout.text>{{ $message }}</flux:callout.text>
                </flux:callout>
            @enderror

            {{-- Receipt details --}}
            @if ($isFollowUp)
                <flux:error name="form.supplier_id" />

                <flux:input wire:model="form.reference_number" label="Reference Number"
                    placeholder="Delivery receipt / invoice no." aria-required="true" />

                <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-datetime-picker wire:model="form.received_date" label="Received Date & Time"
                        hint="When the stock arrived and was received into storage." required />
                    <x-datetime-picker wire:model="form.delivery_date" label="Delivery Date & Time"
                        hint="The date and time the supplier delivered it, as on their delivery receipt." required />
                </div>
            @else
                <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:radio.group wire:model.live="receiptType" label="Receipt Type" variant="segmented">
                        <flux:radio value="purchase" label="Purchase" />
                        <flux:radio value="donation" label="Donation" />
                    </flux:radio.group>

                    <flux:radio.group wire:model.live="form.status" label="Delivery status" variant="segmented" aria-required="true">
                        <flux:radio :value="\App\Enums\ReceiptStatus::Complete->value" label="Complete" />
                        <flux:radio :value="\App\Enums\ReceiptStatus::Partial->value" label="Partial" />
                    </flux:radio.group>
                </div>
                <flux:error name="form.is_donation" />

                <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:select wire:model="form.supplier_id" label="Supplier" placeholder="Select supplier" aria-required="true">
                        @foreach ($this->suppliers as $supplier)
                            <flux:select.option value="{{ $supplier->id }}">{{ $supplier->name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model="form.reference_number" label="Reference Number"
                        placeholder="Delivery receipt / invoice no." aria-required="true" />

                    <flux:input wire:model="form.purchase_order_number" label="PO Number"
                        :badge="$receiptType === 'donation' ? 'Optional' : null" :aria-required="$receiptType !== 'donation' ? 'true' : null" />
                </div>

                <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-datetime-picker wire:model="form.received_date" label="Received Date & Time"
                        hint="When the stock arrived and was received into storage." required />
                    <x-datetime-picker wire:model="form.delivery_date" label="Delivery Date & Time"
                        hint="The date and time the supplier delivered it, as on their delivery receipt." required />
                </div>
            @endif

            <flux:error name="form.items" :deep="false" />

            @if ($isFollowUp)
                {{-- Follow-up: one table of what is outstanding and what arrives now --}}
                <div class="space-y-3">
                    <flux:heading>Items</flux:heading>

                    <flux:table class="stack-table">
                        <flux:table.columns>
                            <flux:table.column>Item</flux:table.column>
                            <flux:table.column align="end">Ordered</flux:table.column>
                            <flux:table.column align="end">Received So Far</flux:table.column>
                            <flux:table.column align="end">Outstanding</flux:table.column>
                            <flux:table.column align="end"><span class="required-mark">Receiving Now</span></flux:table.column>
                            <flux:table.column align="end">After This Delivery</flux:table.column>
                        </flux:table.columns>

                        <flux:table.rows>
                            @foreach ($this->followUpRows as $row)
                                @php
                                    $i = $row['index'];
                                    $item = $row['item'];
                                    // A line receiving nothing creates no batch, so it needs no location, cost or expiry.
                                    $receivesNothing = is_numeric($form->items[$i]['quantity'] ?? null) && (int) $form->items[$i]['quantity'] === 0;
                                @endphp

                                <flux:table.row :key="'follow-up-row-'.$i">
                                    <flux:table.cell>
                                        <flux:text variant="strong" class="font-medium">{{ $item?->name ?? '—' }}</flux:text>
                                        <flux:text size="sm">{{ $item?->item_code }}</flux:text>
                                        <flux:error name="form.items.{{ $i }}.inventory_item_id" />
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ number_format($row['ordered']) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ number_format($row['received']) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ number_format($row['outstanding']) }}</flux:table.cell>
                                    <flux:table.cell align="end">
                                        <div class="ms-auto w-28">
                                            <flux:input type="number" min="0" size="sm"
                                                wire:model.live.debounce.300ms="form.items.{{ $i }}.quantity"
                                                aria-label="Receiving now for {{ $item?->name }}{{ $item ? ' ('.$item->unit.')' : '' }}" aria-required="true" />
                                        </div>
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">
                                        @if ($row['remaining_after'] === 0)
                                            <flux:badge size="sm" color="green">Complete</flux:badge>
                                        @else
                                            {{ number_format($row['remaining_after']) }}
                                            <flux:text inline size="sm">{{ $item?->unit }}</flux:text>
                                        @endif
                                    </flux:table.cell>
                                </flux:table.row>

                                <flux:table.row :key="'follow-up-details-'.$i" class="!border-t-0">
                                    <flux:table.cell colspan="6" class="!pt-0">
                                        <div class="field-row grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                            <flux:select size="sm" wire:model="form.items.{{ $i }}.storage_location_id"
                                                label="Storage Location" placeholder="Select location" :aria-required="! $receivesNothing ? 'true' : null">
                                                @foreach ($this->storageLocations as $location)
                                                    <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                                                @endforeach
                                            </flux:select>

                                            <flux:field>
                                                <flux:label>Unit cost</flux:label>
                                                <flux:input.group>
                                                    <flux:input.group.prefix size="sm">₱</flux:input.group.prefix>
                                                    <flux:input size="sm" type="number" min="0" step="0.01"
                                                        wire:model="form.items.{{ $i }}.unit_cost" placeholder="0.00" :aria-required="! $receivesNothing ? 'true' : null" />
                                                </flux:input.group>
                                                <flux:error name="form.items.{{ $i }}.unit_cost" />
                                            </flux:field>

                                            <flux:input size="sm" wire:model="form.items.{{ $i }}.batch_number"
                                                label="Batch No." badge="Optional" placeholder="Auto-generated if blank" />

                                            <flux:input size="sm" wire:model="form.items.{{ $i }}.lot_number"
                                                label="Lot No." badge="Optional" placeholder="Auto-generated if blank" />

                                            <x-date-picker wire:model="form.items.{{ $i }}.manufactured_date"
                                                label="Manufactured" badge="Optional" clearable />

                                            <x-date-picker wire:model="form.items.{{ $i }}.expiration_date"
                                                label="Expiration" :badge="$item?->requires_expiry ? null : 'Optional'"
                                                :disabled="$item && ! $item->requires_expiry" align="end" clearable :required="$item?->requires_expiry && ! $receivesNothing" />
                                        </div>
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                </div>

                {{-- Previous deliveries --}}
                @if ($timeline = $this->followUpTimeline)
                    <details class="group rounded-lg border border-zinc-200 dark:border-zinc-700">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 text-sm font-medium text-zinc-800 dark:text-white [&::-webkit-details-marker]:hidden">
                            Previous deliveries ({{ count($timeline['deliveries']) }})
                            <flux:icon name="chevron-down" variant="micro" class="text-zinc-400 transition-transform group-open:rotate-180" />
                        </summary>
                        <ol class="space-y-2 border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">
                            @foreach ($timeline['deliveries'] as $delivery)
                                <li wire:key="previous-delivery-{{ $delivery['id'] }}" class="space-y-0.5">
                                    <div class="flex flex-wrap items-center gap-x-2">
                                        <span class="font-mono text-sm font-medium text-zinc-800 dark:text-white">{{ $delivery['reference_number'] }}</span>
                                        <flux:text size="sm" inline>{{ $delivery['received_date']->format('M d, Y h:i A') }}</flux:text>
                                    </div>
                                    <flux:text size="sm" class="tabular-nums">
                                        @if (count($delivery['items']))
                                            {{ collect($delivery['items'])->map(fn ($d) => number_format($d['qty']).' '.$d['unit'].' '.$d['name'])->implode(', ') }}
                                        @else
                                            Received nothing
                                        @endif
                                    </flux:text>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            @else
                {{-- New receipt: one card per line --}}
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <flux:heading>Batches</flux:heading>
                        <flux:button size="sm" variant="ghost" icon="plus" type="button" wire:click="addItem" data-edits>
                            Add line
                        </flux:button>
                    </div>

                    @if ($isPartial)
                        <flux:text size="sm">Enter what was ordered and what arrived now. Lines can receive 0.</flux:text>
                    @endif

                    @php
                        $itemOptions = $this->inventoryItems
                            ->map(fn ($inventoryItem) => [
                                'value' => $inventoryItem->id,
                                'label' => $inventoryItem->item_code.' — '.$inventoryItem->name,
                            ])
                            ->values();
                    @endphp

                    @foreach ($form->items as $i => $row)
                        @php
                            $item = $this->inventoryItems->get($row['inventory_item_id']);
                            $receivesNothing = $isPartial && is_numeric($row['quantity'] ?? null) && (int) $row['quantity'] === 0;
                        @endphp

                        <flux:card size="sm" wire:key="receipt-line-{{ $row['uid'] ?? 'index-'.$i }}" wire:transition class="space-y-4">

                            <div class="flex items-center justify-between">
                                <flux:text class="font-medium">Line {{ $i + 1 }}</flux:text>
                                @if (count($form->items) > 1)
                                    <flux:button size="sm" variant="ghost" icon="trash" type="button"
                                        class="text-red-500" wire:click="removeItem({{ $i }})" data-edits
                                        aria-label="Remove line {{ $i + 1 }}" />
                                @endif
                            </div>

                            <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                {{-- Keyed by position too: the binding path is fixed when Alpine starts --}}
                                <x-searchable-select wire:model.live="form.items.{{ $i }}.inventory_item_id"
                                    wire:key="receipt-item-{{ $row['uid'] ?? 'index' }}-{{ $i }}" label="Item"
                                    placeholder="Select item" :options="$itemOptions" required />

                                <flux:select wire:model="form.items.{{ $i }}.storage_location_id"
                                    label="Storage Location" placeholder="Select location" :aria-required="! $receivesNothing ? 'true' : null">
                                    @foreach ($this->storageLocations as $location)
                                        <flux:select.option value="{{ $location->id }}">{{ $location->name }}</flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:input wire:model="form.items.{{ $i }}.batch_number" label="Batch No." badge="Optional"
                                    placeholder="Auto-generated if blank" />

                                <flux:input wire:model="form.items.{{ $i }}.lot_number" label="Lot No." badge="Optional"
                                    placeholder="Auto-generated if blank" />

                                @if ($isPartial)
                                    <flux:input type="number" min="0" wire:model="form.items.{{ $i }}.ordered_qty"
                                        label="Ordered Qty{{ $item ? ' ('.$item->unit.')' : '' }}" aria-required="true" />
                                @endif

                                <flux:input type="number" min="{{ $isPartial ? 0 : 1 }}"
                                    wire:model="form.items.{{ $i }}.quantity"
                                    label="{{ $isPartial ? 'Received Now' : 'Quantity' }}{{ $item ? ' ('.$item->unit.')' : '' }}" aria-required="true" />

                                <flux:field>
                                    <flux:label>Unit cost</flux:label>
                                    <flux:input.group>
                                        <flux:input.group.prefix>₱</flux:input.group.prefix>
                                        <flux:input type="number" min="0" step="0.01"
                                            wire:model="form.items.{{ $i }}.unit_cost" placeholder="0.00" :aria-required="! $receivesNothing ? 'true' : null" />
                                    </flux:input.group>
                                    <flux:error name="form.items.{{ $i }}.unit_cost" />
                                </flux:field>

                                <x-date-picker wire:model="form.items.{{ $i }}.manufactured_date"
                                    label="Manufactured" badge="Optional" clearable />

                                <x-date-picker wire:model="form.items.{{ $i }}.expiration_date"
                                    label="Expiration" :badge="$item?->requires_expiry ? null : 'Optional'"
                                    :disabled="$item && ! $item->requires_expiry" align="end" clearable :required="$item?->requires_expiry && ! $receivesNothing" />
                            </div>
                        </flux:card>
                    @endforeach
                </div>
            @endif

            <flux:textarea wire:model="form.remarks" label="Remarks" rows="2" />

            {{-- Attachments --}}
            <div class="space-y-3">
                @if ($isFollowUp)
                    <flux:field>
                        <x-field-label label="Add More Files" badge="Optional"
                            :hint="'Files from '.$root?->reference_number.' are reused for this delivery. Add any new delivery receipt or invoice.'" />
                        <flux:input type="file" wire:model="attachments" multiple />
                        <flux:error name="attachments" />
                    </flux:field>
                @else
                    <flux:field>
                        <x-field-label label="Attachments"
                            hint="At least one file: delivery receipt, invoice or deed of donation." />
                        <flux:input type="file" wire:model="attachments" multiple aria-required="true" />
                        <flux:error name="attachments" />
                    </flux:field>
                @endif
                {{-- The file input shows its own errors, including attachments.* --}}
            </div>

            <div class="flex items-center justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <div wire:dirty class="me-auto">
                    <flux:badge size="sm" color="amber" icon="pencil-square">Unsaved changes</flux:badge>
                </div>
                <flux:button variant="ghost" type="button" x-on:click="tryClose()">Cancel</flux:button>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled"
                    wire:target="attachments">
                    Save Receipt
                </flux:button>
            </div>
        </form>
    </div>
</flux:modal>

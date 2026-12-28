{{-- Replica of livewire/inventory/receiving.blade.php (list) plus its Receive Stock modal
     (receiving-create-form) as a demo <flux:modal>. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
@php $delivery = ($demo['rows'] ?? [])[0] ?? []; @endphp

<div class="space-y-6">
    <flux:card variant="default">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:heading size="xl" level="2">Receiving</flux:heading>
                <flux:text class="mt-1">Manage incoming inventory item batches.</flux:text>
            </div>

            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                <flux:input aria-label="Search receipts" class="w-full sm:w-64" icon="magnifying-glass" size="sm"
                    placeholder="Search receipts" />
                <flux:select class="w-40" size="sm" aria-label="Receipt type" data-tour="receiving.type">
                    <flux:select.option value="">All receipts</flux:select.option>
                    <flux:select.option value="purchase">Purchases</flux:select.option>
                    <flux:select.option value="donation">Donations</flux:select.option>
                </flux:select>
                <flux:button type="button" size="sm" variant="primary" icon="plus" data-tour="receiving.add"
                    x-on:click="$flux.modal('demo-receive').show()">Receive Stock</flux:button>
            </div>
        </div>

        <flux:table data-tour="receiving.table">
            <flux:table.columns>
                <flux:table.column sortable>Reference No.</flux:table.column>
                <flux:table.column sortable>Supplier</flux:table.column>
                <flux:table.column sortable>PO No.</flux:table.column>
                <flux:table.column sortable>Received Date</flux:table.column>
                <flux:table.column sortable>Received By</flux:table.column>
                <flux:table.column>Batches</flux:table.column>
                <flux:table.column>Total Qty</flux:table.column>
                <flux:table.column sortable>Status</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['rows'] ?? [] as $row)
                    <flux:table.row :key="'demo-receipt-'.$loop->index">
                        <flux:table.cell variant="strong">
                            <div class="flex flex-wrap items-center gap-2">
                                {{ $row['reference_number'] ?? '' }}
                                @if (! empty($row['is_donation']))
                                    <flux:badge size="sm" color="sky">Donation</flux:badge>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $row['supplier'] ?? '' }}</flux:table.cell>
                        <flux:table.cell variant="muted">{{ $row['po_number'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            {{ $row['received_date'] ?? '' }}
                            <flux:text size="sm">{{ $row['received_time'] ?? '' }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell variant="muted">{{ $row['received_by'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['batches'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell>{{ $row['total_qty'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'"
                                :data-tour="$loop->first ? 'receiving.status' : null">
                                {{ $row['status_label'] ?? '' }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button type="button" size="sm" variant="ghost" icon="ellipsis-horizontal"
                                    aria-label="Actions" />
                                <flux:menu>
                                    <flux:menu.item icon="eye">View details</flux:menu.item>
                                    <flux:menu.item icon="cube">View stock batches ({{ $row['batches'] ?? 0 }})</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

{{-- Replica of the Receive Stock modal (livewire/inventory/receiving-create-form.blade.php). Opened by the button
     above or by the tour. No <form>, no submit: every field is disabled or read-only and Save Receipt is inert. --}}
<flux:modal name="demo-receive" class="w-[1100px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <flux:heading size="lg">Receive Stock</flux:heading>
            <flux:text class="mt-1">Record a delivery and the batches that came with it.</flux:text>
        </div>

        <div class="space-y-6" data-tour="receiving.form">
            <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:radio.group label="Receipt Type" variant="segmented" disabled>
                    <flux:radio value="purchase" label="Purchase" :checked="empty($delivery['is_donation'])" />
                    <flux:radio value="donation" label="Donation" :checked="! empty($delivery['is_donation'])" />
                </flux:radio.group>
                <flux:radio.group label="Delivery status" variant="segmented" disabled aria-required="true">
                    <flux:radio value="complete" label="Complete" checked />
                    <flux:radio value="partial" label="Partial" />
                </flux:radio.group>
            </div>

            <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select label="Supplier" disabled aria-required="true">
                    <flux:select.option selected>{{ $delivery['supplier'] ?? '' }}</flux:select.option>
                </flux:select>
                <flux:input label="Reference Number" :value="$delivery['reference_number'] ?? ''" readonly aria-required="true" />
                <flux:input label="PO Number" :badge="! empty($delivery['is_donation']) ? 'Optional' : null"
                    :value="$delivery['po_number'] ?? ''" readonly :aria-required="empty($delivery['is_donation']) ? 'true' : null" />
                <x-datetime-picker label="Received Date & Time" disabled
                    hint="When the stock arrived and was received into storage."
                    :placeholder="trim(($delivery['received_date'] ?? '').' '.($delivery['received_time'] ?? ''))" required />
                <x-datetime-picker label="Delivery Date & Time" disabled
                    hint="The date and time the supplier delivered it, as on their delivery receipt."
                    :placeholder="trim(($delivery['received_date'] ?? '').' '.($delivery['received_time'] ?? ''))" required />
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <flux:heading>Batches</flux:heading>
                <flux:button size="sm" variant="ghost" icon="plus" type="button">Add line</flux:button>
            </div>

            @foreach ($demo['lines'] ?? [] as $line)
                <flux:card size="sm" class="space-y-4" wire:key="demo-receive-line-{{ $loop->index }}"
                    :data-tour="$loop->first ? 'receiving.batch' : null">
                    <div class="flex items-center justify-between">
                        <flux:text class="font-medium">Line {{ $loop->iteration }}</flux:text>
                        <flux:button size="sm" variant="ghost" icon="trash" type="button" class="text-red-500"
                            aria-label="Remove line {{ $loop->iteration }}" />
                    </div>

                    <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <flux:select label="Item" disabled aria-required="true">
                            <flux:select.option selected>{{ $line['item'] ?? '' }}</flux:select.option>
                        </flux:select>
                        <flux:select label="Storage Location" disabled aria-required="true">
                            <flux:select.option selected>{{ $line['location'] ?? '' }}</flux:select.option>
                        </flux:select>
                        <flux:input label="Batch No." badge="Optional" :value="$line['batch_number'] ?? ''" readonly />
                        <flux:input label="Lot No." badge="Optional" :value="$line['lot_number'] ?? ''" readonly />
                        <flux:input label="Quantity{{ ! empty($line['unit']) ? ' ('.$line['unit'].')' : '' }}"
                            :value="$line['qty'] ?? ''" readonly aria-required="true" />
                        <flux:field>
                            <flux:label>Unit cost</flux:label>
                            <flux:input.group>
                                <flux:input.group.prefix>₱</flux:input.group.prefix>
                                <flux:input :value="ltrim((string) ($line['unit_cost'] ?? ''), '₱')" readonly aria-required="true" />
                            </flux:input.group>
                        </flux:field>
                        <x-date-picker label="Manufactured" badge="Optional" disabled />
                        <x-date-picker label="Expiration" disabled align="end"
                            :placeholder="$line['expiration_date'] ?? '—'" required />
                    </div>
                </flux:card>
            @endforeach
        </div>

        <flux:textarea label="Remarks" rows="2" readonly />

        <flux:field>
            <x-field-label label="Attachments"
                hint="At least one file: delivery receipt, invoice or deed of donation." />
            <flux:input type="file" disabled aria-required="true" />
        </flux:field>

        <div class="flex items-center justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="button" variant="primary" data-tour="receiving.save">Save Receipt</flux:button>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'receiving.add', 'title' => 'Receive stock', 'description' => 'When a delivery arrives, open Receive Stock. This is the only way new batches enter the system.', 'side' => 'left'],
    ['anchor' => 'receiving.form', 'title' => 'The delivery', 'description' => 'Pick the supplier, enter the delivery receipt number and when it arrived. Mark donations with the receipt type.', 'side' => 'bottom', 'modal' => 'demo-receive'],
    ['anchor' => 'receiving.batch', 'title' => 'One batch per line', 'description' => 'Each line becomes a batch with its own location, lot and expiry. Expiry is required for items that track it.', 'side' => 'top', 'modal' => 'demo-receive'],
    ['anchor' => 'receiving.save', 'title' => 'Save the delivery', 'description' => 'Saving writes the batches and an entry in the stock ledger. In this demo the button does nothing.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-receive'],
    ['anchor' => 'receiving.status', 'title' => 'Complete or partial', 'description' => 'A partial delivery stays open so you can receive the rest later.'],
]" />

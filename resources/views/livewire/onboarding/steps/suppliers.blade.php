{{-- Replica of livewire/inventory/suppliers.blade.php, fed by $demo. Read-only: no wire: actions. --}}
@php $supplier = ($demo['rows'] ?? [])[0] ?? []; @endphp

<flux:card>
    <div class="mb-4">
        <flux:heading size="xl" level="2">Suppliers</flux:heading>
        <flux:text class="mt-1">Manage the suppliers you receive stock from.</flux:text>
    </div>

    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search suppliers" icon="magnifying-glass" size="sm"
                placeholder="Search name, contact person, phone, email" />
        </div>

        <div class="flex items-center gap-2">
            <flux:select aria-label="Filter by status" size="sm" class="md:w-48" data-tour="suppliers.status-filter">
                <flux:select.option value="all">All statuses</flux:select.option>
                <flux:select.option value="active">Active</flux:select.option>
                <flux:select.option value="inactive">Inactive</flux:select.option>
            </flux:select>

            <flux:button type="button" size="sm" icon="plus" data-tour="suppliers.add"
                x-on:click="$flux.modal('demo-supplier-create').show()">Add supplier</flux:button>
        </div>
    </div>

    <flux:table data-tour="suppliers.table">
        <flux:table.columns>
            <flux:table.column sortable>Name</flux:table.column>
            <flux:table.column sortable>Contact</flux:table.column>
            <flux:table.column sortable>Deliveries</flux:table.column>
            <flux:table.column sortable>Last Delivery</flux:table.column>
            <flux:table.column sortable>Status</flux:table.column>
            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($demo['rows'] ?? [] as $row)
                <flux:table.row :key="'demo-supplier-'.$loop->index">
                    <flux:table.cell variant="strong">
                        {{ $row['name'] ?? '' }}
                        @if (! empty($row['address']))
                            <flux:text size="sm" class="max-w-64 truncate font-normal">{{ $row['address'] }}</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        <div>{{ $row['contact_person'] ?? '—' }}</div>
                        <flux:text size="sm">
                            {{ collect([$row['contact'] ?? null, $row['email'] ?? null])->filter()->join(' · ') }}
                        </flux:text>
                    </flux:table.cell>

                    <flux:table.cell>{{ number_format((int) ($row['deliveries'] ?? 0)) }}</flux:table.cell>

                    <flux:table.cell :variant="empty($row['last_delivery']) ? 'muted' : null">
                        {{ $row['last_delivery'] ?? 'Never' }}
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:badge size="sm" :color="($row['is_active'] ?? true) ? 'green' : 'zinc'">
                            {{ ($row['is_active'] ?? true) ? 'Active' : 'Inactive' }}
                        </flux:badge>
                    </flux:table.cell>

                    <flux:table.cell>
                        <div class="flex justify-end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal"
                                    inset="top bottom" aria-label="Actions"
                                    :data-tour="$loop->first ? 'suppliers.actions' : null" />

                                <flux:menu>
                                    <flux:menu.item icon="pencil-square">Edit</flux:menu.item>
                                    <flux:menu.item icon="no-symbol">Deactivate</flux:menu.item>
                                    <flux:menu.separator />
                                    <flux:menu.item icon="trash" variant="danger">Delete</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</flux:card>

{{-- Replica of the Add supplier modal (livewire/inventory/supplier-form.blade.php).
     No <form>, no submit: every field is disabled or read-only and Save Supplier is inert. --}}
<flux:modal name="demo-supplier-create" class="md:w-[560px]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <flux:heading size="lg">Add supplier</flux:heading>
            <flux:text class="mt-1">Suppliers are picked when you receive stock.</flux:text>
        </div>

        <div class="space-y-4" data-tour="suppliers.form">
            <flux:input label="Supplier Name" :value="$supplier['name'] ?? ''" readonly aria-required="true" />

            <div class="field-row grid gap-4 sm:grid-cols-2">
                <flux:input label="Contact Person" :value="$supplier['contact_person'] ?? ''" readonly />
                <flux:input label="Contact Number" :value="$supplier['contact'] ?? ''" readonly />
            </div>

            <flux:input type="email" label="Email" :value="$supplier['email'] ?? ''" readonly />

            <flux:input label="Address" :value="$supplier['address'] ?? ''" readonly />

            <flux:textarea label="Notes" rows="2" readonly>{{ $supplier['notes'] ?? '' }}</flux:textarea>

            <flux:field variant="inline">
                <x-field-label label="Active"
                    hint="Inactive suppliers can't be picked when receiving stock." />
                <flux:switch :checked="(bool) ($supplier['is_active'] ?? true)" disabled />
            </flux:field>
        </div>

        <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="button" variant="primary" data-tour="suppliers.save">Save Supplier</flux:button>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'suppliers.add', 'title' => 'Add a supplier', 'description' => 'Record each company that delivers or donates stock to you. Any supplier can do both; donations are marked on the delivery itself.'],
    ['anchor' => 'suppliers.form', 'title' => 'Supplier details', 'description' => 'Only the name is required. Contact details and notes help when you need to reorder.', 'side' => 'bottom', 'modal' => 'demo-supplier-create'],
    ['anchor' => 'suppliers.save', 'title' => 'Save the supplier', 'description' => 'Once saved and active, the supplier can be picked in Receiving. In this demo the button does nothing.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-supplier-create'],
    ['anchor' => 'suppliers.table', 'title' => 'Delivery history', 'description' => 'See how many deliveries each supplier has made and when the last one arrived.', 'side' => 'top'],
    ['anchor' => 'suppliers.actions', 'title' => 'Edit or deactivate', 'description' => 'A supplier with deliveries cannot be deleted, only deactivated. Inactive suppliers are hidden from Receiving.', 'side' => 'left'],
    ['anchor' => 'suppliers.status-filter', 'title' => 'Filter by status', 'description' => 'Show active, inactive or all suppliers.'],
]" />

{{-- Replica of livewire/inventory/items.blade.php, fed by $demo. Read-only: no wire: actions.
     The Add item modal below shows the property item so every field is filled. --}}
@php $item = collect($demo['rows'] ?? [])->firstWhere('is_property', true) ?? []; @endphp

<flux:card variant="default">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="2">Items</flux:heading>
            <flux:text class="mt-1">Manage your inventory items.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search items" class="w-full sm:w-64" icon="magnifying-glass" size="sm"
                placeholder="Search Items" />
            <flux:button type="button" size="sm" icon="plus" data-tour="items.add"
                x-on:click="$flux.modal('demo-item-create').show()">Add item</flux:button>
        </div>
    </div>

    <flux:table data-tour="items.table">
        <flux:table.columns>
            <flux:table.column sortable>Item Code</flux:table.column>
            <flux:table.column sortable>Name</flux:table.column>
            <flux:table.column sortable>Unit</flux:table.column>
            <flux:table.column sortable>Requires Expiry</flux:table.column>
            <flux:table.column sortable>Minimum Stock</flux:table.column>
            <flux:table.column sortable>Reorder Level</flux:table.column>
            <flux:table.column sortable>Status</flux:table.column>
            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($demo['rows'] ?? [] as $row)
                <flux:table.row :key="'demo-item-'.$loop->index">
                    <flux:table.cell>{{ $row['item_code'] ?? '' }}</flux:table.cell>
                    <flux:table.cell>
                        <span @if (! empty($row['is_property'])) data-tour="items.property" @endif>{{ $row['name'] ?? '' }}</span>
                    </flux:table.cell>
                    <flux:table.cell variant="muted">{{ $row['unit'] ?? '' }}</flux:table.cell>
                    <flux:table.cell variant="muted">
                        <span @if ($loop->first) data-tour="items.expiry" @endif>
                            {{ ! empty($row['requires_expiry']) ? 'Yes' : 'No' }}
                        </span>
                    </flux:table.cell>
                    <flux:table.cell>{{ $row['minimum_stock'] ?? 0 }}</flux:table.cell>
                    <flux:table.cell>
                        <span @if ($loop->first) data-tour="items.reorder" @endif>{{ $row['reorder_level'] ?? 0 }}</span>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="($row['is_active'] ?? true) ? 'green' : 'zinc'">
                            {{ ($row['is_active'] ?? true) ? 'Active' : 'Inactive' }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:dropdown position="bottom" align="end">
                            <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal"
                                aria-label="Actions" />
                            <flux:menu>
                                <flux:menu.item icon="eye">View</flux:menu.item>
                                <flux:menu.item icon="pencil-square">Edit</flux:menu.item>
                            </flux:menu>
                        </flux:dropdown>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</flux:card>

{{-- Replica of the Add item modal (livewire/inventory/item-create-form.blade.php), filled with the property item.
     No <form>, no submit: every field is disabled or read-only and Save Item is inert. --}}
<flux:modal name="demo-item-create" class="md:w-[600px]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <flux:heading size="lg">Add inventory item</flux:heading>
            <flux:text class="mt-1">Add a new inventory item and configure its stock settings.</flux:text>
        </div>

        <div class="space-y-4">
            <div class="space-y-4" data-tour="items.form">
                <flux:input label="Item Code" :value="$item['item_code'] ?? ''" readonly aria-required="true" />
                <flux:field>
                    <x-field-label label="Item Name"
                        hint='Enter the exact full name: brand, model or size, and what the product is. Example: "Epson 005 Black Ink Bottle", not "Black ink" or "Epson 005".' />
                    <flux:input :value="$item['name'] ?? ''" readonly aria-required="true" />
                </flux:field>

                <flux:field>
                    <flux:label>Categories</flux:label>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($item['categories'] ?? [] as $category)
                            <flux:badge size="sm">{{ $category }}</flux:badge>
                        @empty
                            <flux:text size="sm">—</flux:text>
                        @endforelse
                    </div>
                </flux:field>

                <flux:input label="Unit" :value="$item['unit'] ?? ''" readonly aria-required="true" />
            </div>

            <div class="field-row grid grid-cols-2 gap-4">
                <flux:input type="number" label="Minimum Stock" :value="$item['minimum_stock'] ?? 0" readonly aria-required="true" />
                <flux:input type="number" label="Reorder Level" :value="$item['reorder_level'] ?? 0" readonly aria-required="true" />
            </div>

            <div class="grid grid-cols-2 items-start gap-4">
                <flux:field variant="inline">
                    <flux:checkbox :checked="! empty($item['requires_expiry'])" disabled />
                    <x-field-label label="Requires Expiry"
                        hint="Item has an expiration date." />
                </flux:field>
                <flux:field variant="inline">
                    <flux:checkbox :checked="(bool) ($item['is_active'] ?? true)" disabled />
                    <x-field-label label="Active"
                        hint="Item is available for use." />
                </flux:field>
            </div>

            <div class="space-y-4" data-tour="items.property-flag">
                <flux:field variant="inline">
                    <flux:switch :checked="! empty($item['is_property'])" disabled />
                    <x-field-label label="Is Property (Equipment / Semi-Expendable)"
                        hint="Issued units go on an ICS or PAR instead of being consumed." />
                </flux:field>

                @if (! empty($item['is_property']))
                    <flux:field>
                        <x-field-label label="Default Useful Life (Years)"
                            hint="Pre-filled on this item's ICS and PAR lines." />
                        <flux:input type="number" :value="$item['default_useful_life_years'] ?? ''" readonly />
                    </flux:field>
                @endif
            </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="button" variant="primary" data-tour="items.save">Save Item</flux:button>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'items.add', 'title' => 'Add an item', 'description' => 'Define each item once: its name, unit, categories and stock thresholds. Batches are added later through Receiving.'],
    ['anchor' => 'items.form', 'title' => 'Item details', 'description' => 'Add a code, categories, unit and the exact full name, like Epson 005 Black Ink Bottle, so similar items are not confused.', 'side' => 'bottom', 'modal' => 'demo-item-create'],
    ['anchor' => 'items.property-flag', 'title' => 'Mark equipment as property', 'description' => 'Turn this on for equipment and semi-expendable items. The default useful life is pre-filled on their ICS and PAR lines.', 'side' => 'top', 'modal' => 'demo-item-create'],
    ['anchor' => 'items.save', 'title' => 'Save the item', 'description' => 'Saving adds the item with no stock yet. In this demo the button does nothing.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-item-create'],
    ['anchor' => 'items.expiry', 'title' => 'Requires expiry', 'description' => 'Items that expire, like Paracetamol 500 mg, are issued earliest-expiry-first (FEFO). Others go out oldest-batch-first (FIFO).'],
    ['anchor' => 'items.reorder', 'title' => 'Reorder level', 'description' => 'When usable stock drops to the reorder level, the item turns Reorder, and anyone with stock alerts on gets an email.'],
    ['anchor' => 'items.property', 'title' => 'Property items', 'description' => 'Equipment such as a laptop is marked as property. Each unit issued gets a brand, model and serial, then lands on an ICS or PAR.'],
]" />

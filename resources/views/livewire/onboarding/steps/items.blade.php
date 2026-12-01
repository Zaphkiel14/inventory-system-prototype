{{-- Replica of livewire/inventory/items.blade.php, fed by $demo. Read-only: no wire: actions. --}}
<flux:card variant="default">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="2">Inventory Items</flux:heading>
            <flux:text class="mt-1">Manage your inventory items.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search items" class="w-full sm:w-64" icon="magnifying-glass" size="sm"
                placeholder="Search Items" />
            <flux:button type="button" size="sm" icon="plus" data-tour="items.add">Add Item</flux:button>
        </div>
    </div>

    <flux:table data-tour="items.table">
        <flux:table.columns>
            <flux:table.column>Item Code</flux:table.column>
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

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'items.add', 'title' => 'Add an item', 'description' => 'Define each item once: its name, unit, categories and stock thresholds. Batches are added later through Receiving.'],
    ['anchor' => 'items.expiry', 'title' => 'Requires expiry', 'description' => 'Items that expire, like Paracetamol 500 mg, are issued earliest-expiry-first (FEFO). Others go out oldest-batch-first (FIFO).'],
    ['anchor' => 'items.reorder', 'title' => 'Reorder level', 'description' => 'When usable stock drops to the reorder level, the item turns Reorder, and anyone with stock alerts on gets an email.'],
    ['anchor' => 'items.property', 'title' => 'Property items', 'description' => 'Equipment such as a laptop is marked as property. Each unit issued gets a brand, model and serial, then lands on an ICS or PAR.'],
]" />

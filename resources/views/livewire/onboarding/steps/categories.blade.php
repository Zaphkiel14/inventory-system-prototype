{{-- Replica of livewire/inventory/categories.blade.php, fed by $demo. Read-only: no wire: actions. --}}
<flux:card>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="2">Inventory Categories</flux:heading>
            <flux:text class="mt-1">Manage your inventory Categories.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search categories" class="w-full sm:w-64" icon="magnifying-glass" size="sm"
                placeholder="Search Categories" data-tour="categories.search" />
            <flux:button type="button" size="sm" icon="plus" data-tour="categories.add">Add Category</flux:button>
        </div>
    </div>

    <flux:table data-tour="categories.table">
        <flux:table.columns sticky>
            <flux:table.column sticky sortable>Name</flux:table.column>
            <flux:table.column sortable>Description</flux:table.column>
            <flux:table.column sortable>Status</flux:table.column>
            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($demo['rows'] ?? [] as $row)
                <flux:table.row :key="'demo-category-'.$loop->index">
                    <flux:table.cell sticky variant="strong">{{ $row['name'] ?? '' }}</flux:table.cell>
                    <flux:table.cell>{{ $row['description'] ?? '' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="($row['is_active'] ?? true) ? 'green' : 'zinc'"
                            :data-tour="$loop->first ? 'categories.status' : null">
                            {{ ($row['is_active'] ?? true) ? 'Active' : 'Inactive' }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal"
                            aria-label="Actions" />
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</flux:card>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'categories.add', 'title' => 'Add a category', 'description' => 'Start here on an empty system. Categories such as Medicines group your items so lists, filters and reports stay tidy.'],
    ['anchor' => 'categories.table', 'title' => 'Your categories', 'description' => 'Every category appears here. Sort by name, description or status using the column headers.', 'side' => 'top'],
    ['anchor' => 'categories.status', 'title' => 'Active or inactive', 'description' => 'Deactivate a category you no longer use instead of deleting it, so older items keep their history.'],
    ['anchor' => 'categories.search', 'title' => 'Search', 'description' => 'Type to filter the list as it grows.'],
]" />

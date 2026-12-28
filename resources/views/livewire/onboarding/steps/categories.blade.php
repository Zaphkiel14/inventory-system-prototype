{{-- Replica of livewire/inventory/categories.blade.php, fed by $demo. Read-only: no wire: actions. --}}
@php $category = ($demo['rows'] ?? [])[0] ?? []; @endphp

<flux:card>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="2">Categories</flux:heading>
            <flux:text class="mt-1">Manage your inventory Categories.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search categories" class="w-full sm:w-64" icon="magnifying-glass" size="sm"
                placeholder="Search Categories" data-tour="categories.search" />
            <flux:button type="button" size="sm" icon="plus" data-tour="categories.add"
                x-on:click="$flux.modal('demo-category-create').show()">Add category</flux:button>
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

{{-- Replica of the Add category modal (livewire/inventory/category-create-form.blade.php).
     No <form>, no submit: every field is disabled or read-only and Save Category is inert. --}}
<flux:modal name="demo-category-create" class="md:w-[600px]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <flux:heading size="lg">Add inventory category</flux:heading>
            <flux:text class="mt-1">Add a new inventory category to group your items.</flux:text>
        </div>

        <div class="space-y-4" data-tour="categories.form">
            <flux:input label="Category Name" :value="$category['name'] ?? ''" readonly aria-required="true" />

            <flux:textarea label="Description" badge="Optional" readonly>{{ $category['description'] ?? '' }}</flux:textarea>

            <flux:field variant="inline">
                <flux:checkbox :checked="(bool) ($category['is_active'] ?? true)" disabled />
                <x-field-label label="Active"
                    hint="Category can be assigned to items." />
            </flux:field>
        </div>

        <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Cancel</flux:button>
            </flux:modal.close>
            <flux:button type="button" variant="primary" data-tour="categories.save">Save Category</flux:button>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'categories.add', 'title' => 'Add a category', 'description' => 'Start here on an empty system. Categories such as Medicines group your items so lists, filters and reports stay tidy.'],
    ['anchor' => 'categories.form', 'title' => 'Name the category', 'description' => 'A name is enough. The description is optional, and only active categories can be assigned to items.', 'side' => 'bottom', 'modal' => 'demo-category-create'],
    ['anchor' => 'categories.save', 'title' => 'Save the category', 'description' => 'Saving adds it to the list, ready to assign to items. In this demo the button does nothing.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-category-create'],
    ['anchor' => 'categories.table', 'title' => 'Your categories', 'description' => 'Every category appears here. Sort by name, description or status using the column headers.', 'side' => 'top'],
    ['anchor' => 'categories.status', 'title' => 'Active or inactive', 'description' => 'Deactivate a category you no longer use instead of deleting it, so older items keep their history.'],
    ['anchor' => 'categories.search', 'title' => 'Search', 'description' => 'Type to filter the list as it grows.'],
]" />

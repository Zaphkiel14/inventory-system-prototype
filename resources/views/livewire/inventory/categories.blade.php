<flux:card>

    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Categories</flux:heading>
            <flux:text class="mt-1">Manage your inventory Categories.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search categories" class="w-full sm:w-64" icon="magnifying-glass" size="sm" placeholder="Search Categories"
                wire:model.live.debounce.500ms="search" />
            <flux:modal.trigger name="create-category">
                <flux:button size="sm" variant="primary" icon="plus">Add category</flux:button>
            </flux:modal.trigger>
            @livewire('inventory.category-create-form')
            @livewire('inventory.category-edit-form')

        </div>
    </div>
    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
    <x-result-count :total="$this->categories->total()" />
    <flux:table :paginate="$this->categories" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60" wire:target="search,clearFilters,sort,gotoPage,nextPage,previousPage,setPage">
        <flux:table.columns sticky>
            <flux:table.column sticky sortable :sorted="$sortBy === 'name'" :aria-sort="$sortBy === 'name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('name')">
                Name
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'description'" :aria-sort="$sortBy === 'description' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('description')">
                Description
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'is_active'" :aria-sort="$sortBy === 'is_active' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('is_active')">
                Status
            </flux:table.column>

            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->categories as $category)
            <flux:table.row :key="$category->id">
                <flux:table.cell sticky variant="strong">
                    {{ $category->name }}
                </flux:table.cell>

                <flux:table.cell>
                    {{ $category->description }}
                </flux:table.cell>

                <flux:table.cell>
                    <flux:badge size="sm" :color="$category->is_active ? 'green' : 'zinc'">
                        {{ $category->is_active ? 'Active' : 'Inactive' }}
                    </flux:badge>
                </flux:table.cell>

                <flux:table.cell>
                    <flux:dropdown position="bottom" align="end">
                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal"
                            aria-label="Actions for {{ $category->name }}" />

                        <flux:menu>
                            <flux:menu.item icon="pencil-square"
                                wire:click="$dispatch('edit-inventory-category', { categoryId: {{ $category->id }} })">
                                Edit
                            </flux:menu.item>
                            <flux:menu.item :icon="$category->is_active ? 'no-symbol' : 'check-circle'"
                                wire:click="toggleActive({{ $category->id }})">
                                {{ $category->is_active ? 'Deactivate' : 'Activate' }}
                            </flux:menu.item>
                        </flux:menu>
                    </flux:dropdown>
                </flux:table.cell>
            </flux:table.row>
            @empty
            <flux:table.row>
                <flux:table.cell colspan="9">
                    <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                        <flux:icon name="inbox" variant="outline" class="size-8 text-zinc-400" />

                        <flux:heading size="sm">
                            {{ $this->hasActiveFilters ? 'No categories match your filters' : 'No categories yet' }}
                        </flux:heading>

                        <flux:text size="sm" class="text-zinc-500">
                            {{ $this->hasActiveFilters ? 'Try a different search.' : 'Add a category to group your items.' }}
                        </flux:text>

                        @if ($this->hasActiveFilters)
                            <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">Clear filters</flux:button>
                        @endif
                    </div>
                </flux:table.cell>
            </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</flux:card>
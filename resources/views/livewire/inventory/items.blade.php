<flux:card variant="default">

    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Items</flux:heading>
            <flux:text class="mt-1">Manage your inventory items.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search items" class="w-full sm:w-64" icon="magnifying-glass" size="sm" placeholder="Search Items"
                wire:model.live.debounce.500ms="search" />
            <flux:select aria-label="Filter by status" size="sm" class="w-full sm:w-36" wire:model.live="status">
                <flux:select.option value="">All statuses</flux:select.option>
                <flux:select.option value="active">Active</flux:select.option>
                <flux:select.option value="inactive">Inactive</flux:select.option>
            </flux:select>
            <flux:select aria-label="Filter by category" size="sm" class="w-full sm:w-48" wire:model.live="category">
                <flux:select.option value="">All categories</flux:select.option>
                @foreach ($this->categories as $categoryId => $categoryName)
                    <flux:select.option value="{{ $categoryId }}">{{ $categoryName }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($this->hasActiveFilters)
                <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="clearFilters">Clear filters</flux:button>
            @endif
            <flux:modal.trigger name="create-item">
                <flux:button size="sm" variant="primary" icon="plus">Add item</flux:button>
            </flux:modal.trigger>
            @livewire('inventory.item-create-form')
            @livewire('inventory.item-edit-form')

        </div>
    </div>
    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
    <x-result-count :total="$this->items->total()" />
    <flux:table :paginate="$this->items" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60" wire:target="search,status,category,clearFilters,sort,gotoPage,nextPage,previousPage,setPage">
        <flux:table.columns >
            <flux:table.column sortable :sorted="$sortBy === 'item_code'" :aria-sort="$sortBy === 'item_code' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('item_code')">
                Item Code
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :aria-sort="$sortBy === 'name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('name')">
                Name
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'unit'" :aria-sort="$sortBy === 'unit' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('unit')">
                Unit
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'available_qty'" :aria-sort="$sortBy === 'available_qty' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('available_qty')">
                Current stock
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'requires_expiry'" :aria-sort="$sortBy === 'requires_expiry' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('requires_expiry')">
                Requires Expiry
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'minimum_stock'" :aria-sort="$sortBy === 'minimum_stock' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('minimum_stock')">
                Minimum Stock
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'reorder_level'" :aria-sort="$sortBy === 'reorder_level' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('reorder_level')">
                Reorder Level
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'is_active'" :aria-sort="$sortBy === 'is_active' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('is_active')">
                Status
            </flux:table.column>

            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->items as $item)
            <flux:table.row :key="$item->id">
                <flux:table.cell >
                    {{ $item->item_code }}
                </flux:table.cell>

                <flux:table.cell>
                    {{ $item->name }}
                </flux:table.cell>

                <flux:table.cell variant="muted">
                    {{ $item->unit }}
                </flux:table.cell>

                <flux:table.cell class="tabular-nums">
                    {{ number_format((int) $item->available_qty) }}
                </flux:table.cell>

                <flux:table.cell variant="muted">
                    {{ $item->requires_expiry ? 'Yes' : 'No' }}
                </flux:table.cell>

                <flux:table.cell>
                    {{ $item->minimum_stock }}
                </flux:table.cell>

                <flux:table.cell>
                    {{ $item->reorder_level }}
                </flux:table.cell>

                <flux:table.cell>
                    <flux:badge size="sm" :color="$item->is_active ? 'green' : 'zinc'">
                        {{ $item->is_active ? 'Active' : 'Inactive' }}
                    </flux:badge>
                </flux:table.cell>

                <flux:table.cell>
                    <flux:dropdown position="bottom" align="end">
                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal"
                            aria-label="Actions for {{ $item->name }}" />

                        <flux:menu>
                            <flux:menu.item icon="eye" x-on:click="$flux.modal('view-item').show(); $wire.view({{ $item->id }})">
                                View
                            </flux:menu.item>
                            <flux:menu.item icon="pencil-square"
                                x-on:click="$flux.modal('edit-item').show(); $dispatch('edit-inventory-item', { itemId: {{ $item->id }} })">
                                Edit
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
                            {{ $this->hasActiveFilters ? 'No items match your filters' : 'No items yet' }}
                        </flux:heading>

                        <flux:text size="sm" class="text-zinc-500">
                            {{ $this->hasActiveFilters ? 'Try a different search or filter.' : 'Add an item to start receiving stock.' }}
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

    {{-- Item details (read-only) --}}
    <flux:modal name="view-item" class="w-[640px] max-w-[95vw]">
        <x-skeleton.modal wire:loading.block wire:target="view" :fields="6" :columns="2" label="Loading item details…" />

        <div wire:loading.remove wire:target="view">
        @if ($viewed = $this->viewing)
            @php
                $available = (int) ($viewed->available_qty ?? 0);
                $committed = (int) ($viewed->committed_qty ?? 0);
                $free = max(0, $available - $committed);
            @endphp

            <div class="space-y-6" wire:key="view-item-{{ $viewed->id }}" wire:transition>
                {{-- Header --}}
                <div class="pr-8">
                    <flux:text size="sm">{{ $viewed->item_code }}</flux:text>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading size="lg" level="2">{{ $viewed->name }}</flux:heading>
                        <flux:badge size="sm" :color="$viewed->is_active ? 'green' : 'zinc'">
                            {{ $viewed->is_active ? 'Active' : 'Inactive' }}
                        </flux:badge>
                        @if ($viewed->stock_status)
                            <flux:tooltip :content="$viewed->stock_status->description()">
                                <div class="inline-flex">
                                    <flux:badge size="sm" :color="$viewed->stock_status->color()">
                                        {{ $viewed->stock_status->label() }}
                                    </flux:badge>
                                </div>
                            </flux:tooltip>
                        @endif
                    </div>
                </div>

                {{-- Stock on hand --}}
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ([
                        ['Available', $available, 'In usable, unexpired batches'],
                        ['Committed', $committed, 'Approved but not yet released'],
                        ['Free', $free, 'Available minus committed'],
                        ['Usable Batches', $viewed->usable_batches_count, number_format($viewed->inventory_batches_count).' batches received in total'],
                    ] as [$label, $value, $hint])
                        <flux:card size="sm" class="space-y-1">
                            <flux:text size="sm">{{ $label }}</flux:text>
                            <flux:heading size="lg" class="tabular-nums">
                                {{ number_format($value) }}
                                @if ($label !== 'Usable Batches')
                                    <flux:text inline size="sm">{{ $viewed->unit }}</flux:text>
                                @endif
                            </flux:heading>
                            <flux:text size="sm">{{ $hint }}</flux:text>
                        </flux:card>
                    @endforeach
                </div>

                {{-- Settings --}}
                <div class="grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3">
                    @foreach ([
                        'Unit' => $viewed->unit,
                        'Requires Expiry' => $viewed->requires_expiry ? 'Yes' : 'No',
                        'Issue Order' => \App\Services\Inventory\BatchAllocator::methodFor($viewed).($viewed->requires_expiry ? ' · earliest expiry first' : ' · oldest batch first'),
                        'Minimum Stock' => number_format($viewed->minimum_stock),
                        'Reorder Level' => number_format($viewed->reorder_level),
                        'Created' => $viewed->created_at?->format('M d, Y h:i A'),
                        'Last Updated' => $viewed->updated_at?->format('M d, Y h:i A'),
                    ] as $label => $value)
                        <div class="min-w-0">
                            <flux:text size="sm">{{ $label }}</flux:text>
                            <flux:text variant="strong" class="break-words">{{ $value ?? '—' }}</flux:text>
                        </div>
                    @endforeach
                </div>

                <flux:separator variant="subtle" />

                {{-- Categories --}}
                <div class="space-y-2">
                    <flux:heading>
                        Categories
                        <flux:text inline size="sm">({{ $viewed->inventoryCategory->count() }})</flux:text>
                    </flux:heading>

                    @if ($viewed->inventoryCategory->isNotEmpty())
                        <div class="divide-y divide-zinc-800/10 dark:divide-white/10">
                            @foreach ($viewed->inventoryCategory as $category)
                                <div class="flex items-start justify-between gap-3 py-2" wire:key="view-cat-{{ $category->id }}">
                                    <div class="min-w-0">
                                        <flux:text variant="strong" class="font-medium">{{ $category->name }}</flux:text>
                                        @if ($category->description)
                                            <flux:text size="sm" class="break-words">{{ $category->description }}</flux:text>
                                        @endif
                                    </div>
                                    @unless ($category->is_active)
                                        <flux:badge size="sm" color="zinc">Inactive</flux:badge>
                                    @endunless
                                </div>
                            @endforeach
                        </div>
                    @else
                        <flux:text size="sm">This item isn't in any category.</flux:text>
                    @endif
                </div>

                <div class="space-y-2">
                    <flux:heading>Related records</flux:heading>
                    <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                        @if ($viewed->inventory_batches_count > 0)
                            <flux:link :href="route('inventory.stocks', ['item' => $viewed->id])" wire:navigate>Batches</flux:link>
                            <flux:link :href="route('monitoring.transaction-history', ['item' => $viewed->id, 'range' => 'all'])" wire:navigate>Transaction history</flux:link>
                        @endif
                        <flux:link :href="route('monitoring.stock-monitoring', ['search' => $viewed->item_code, 'expanded' => $viewed->id])" wire:navigate>Stock monitoring</flux:link>
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Close</flux:button>
                    </flux:modal.close>
                    <flux:button icon="pencil-square" wire:click="editViewing">Edit</flux:button>
                </div>
            </div>
        @endif
        </div>
    </flux:modal>

</flux:card>
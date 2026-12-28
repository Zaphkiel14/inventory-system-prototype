<section class="w-full">
    @include('partials.configuration-heading', ['title' => __('Storage Locations'), 'subtitle' => __('Rooms, shelves and bins where stock is kept.')])

    <x-configurations.layout>

        <div class="flex items-center justify-between gap-2 mb-4">
            <flux:input aria-label="Search storage locations" class="max-w-64" icon="magnifying-glass" size="sm" placeholder="Search storage locations"
                wire:model.live.debounce.500ms="search" />

            <flux:button size="sm" variant="primary" icon="plus" x-on:click="$flux.modal('storage-location-form').show(); $dispatch('add-storage-location')">
                Add storage location
            </flux:button>
        </div>

        <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
        <x-result-count :total="$this->locations->total()" />
        <flux:table :paginate="$this->locations" class="stack-table transition-opacity"
            wire:loading.delay.class="opacity-60" wire:target="search,sort,delete,gotoPage,nextPage,previousPage,setPage">
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortBy === 'name'" :aria-sort="$sortBy === 'name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('name')">
                    Name
                </flux:table.column>

                <flux:table.column sortable :sorted="$sortBy === 'type'" :aria-sort="$sortBy === 'type' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('type')">
                    Type
                </flux:table.column>

                <flux:table.column sortable :sorted="$sortBy === 'inventory_batches_count'" :aria-sort="$sortBy === 'inventory_batches_count' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null"
                    :direction="$sortDirection" wire:click="sort('inventory_batches_count')">
                    Batches
                </flux:table.column>

                <flux:table.column />
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->locations as $location)
                    <flux:table.row :key="$location->id">
                        <flux:table.cell variant="strong">{{ $location->name }}</flux:table.cell>

                        <flux:table.cell>
                            <flux:badge size="sm" color="zinc">{{ $location->type }}</flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>{{ $location->inventory_batches_count }}</flux:table.cell>

                        <flux:table.cell align="end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom"
                                    aria-label="Actions for {{ $location->name }}" />

                                <flux:menu>
                                    <flux:menu.item icon="pencil-square"
                                        x-on:click="$flux.modal('storage-location-form').show(); $dispatch('edit-storage-location', { id: {{ $location->id }} })">
                                        Edit
                                    </flux:menu.item>

                                    <flux:menu.separator />

                                    <flux:menu.item icon="trash" variant="danger"
                                        x-on:click="$dispatch('confirm-action', {
                                            title: 'Delete this storage location?',
                                            message: {{ \Illuminate\Support\Js::from($location->name.' will be deleted. This cannot be undone.') }},
                                            confirmLabel: 'Delete storage location',
                                            cancelLabel: 'Keep storage location',
                                            destructive: true,
                                            run: () => $wire.delete({{ \Illuminate\Support\Js::from($location->id) }}),
                                        })">
                                        Delete
                                    </flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4">
                            <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                                <flux:icon name="inbox" variant="outline" class="size-8 text-zinc-400" />
                                <flux:heading size="sm">No storage locations found</flux:heading>
                                <flux:text size="sm" class="text-zinc-500">
                                    There are currently no storage locations to display.
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <livewire:configurations.storage-location-form />
    </x-configurations.layout>
</section>

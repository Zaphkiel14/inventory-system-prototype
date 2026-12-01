{{-- Replica of livewire/configurations/storage-locations.blade.php, fed by $demo. Read-only: no wire: actions. --}}
<section class="w-full">
    <div class="relative mb-6 w-full">
        <flux:heading size="xl" level="2">Configurations</flux:heading>
        <flux:subheading size="lg" class="mb-6">Storage locations, property document rules and sticker sheet layouts</flux:subheading>
        <flux:separator variant="subtle" />
    </div>

    <div class="flex items-start max-md:flex-col">
        <div class="me-10 w-full pb-4 md:w-[220px]">
            <flux:navlist aria-label="Configurations" data-tour="storage-locations.sections">
                <flux:navlist.item current>Storage Locations</flux:navlist.item>
                <flux:navlist.item>Property Settings</flux:navlist.item>
                <flux:navlist.item>Sticker Profiles</flux:navlist.item>
            </flux:navlist>
        </div>

        <flux:separator class="md:hidden" />

        <div class="flex-1 self-stretch max-md:pt-6">
            <flux:heading>Storage Locations</flux:heading>
            <flux:subheading>Rooms, shelves and bins where stock is kept.</flux:subheading>

            <div class="mt-5 w-full">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <flux:input aria-label="Search storage locations" class="max-w-64" icon="magnifying-glass" size="sm"
                        placeholder="Search storage locations" />
                    <flux:button type="button" size="sm" icon="plus" data-tour="storage-locations.add">
                        Add Storage Location
                    </flux:button>
                </div>

                <flux:table data-tour="storage-locations.table">
                    <flux:table.columns>
                        <flux:table.column sortable>Name</flux:table.column>
                        <flux:table.column sortable>Type</flux:table.column>
                        <flux:table.column sortable>Batches</flux:table.column>
                        <flux:table.column />
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($demo['rows'] ?? [] as $row)
                            <flux:table.row :key="'demo-location-'.$loop->index">
                                <flux:table.cell variant="strong">{{ $row['name'] ?? '' }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" color="zinc">{{ $row['type'] ?? '' }}</flux:badge>
                                </flux:table.cell>
                                <flux:table.cell>{{ $row['batches'] ?? 0 }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal"
                                        inset="top bottom" aria-label="Actions" />
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>
        </div>
    </div>
</section>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'storage-locations.sections', 'title' => 'Configurations', 'description' => 'Storage locations sit under Configurations, next to property document rules and sticker sheet layouts.', 'side' => 'right'],
    ['anchor' => 'storage-locations.add', 'title' => 'Add a location', 'description' => 'Add each room, shelf or bin where stock is kept, such as the Main Pharmacy. Receiving asks where each batch goes.', 'side' => 'left'],
    ['anchor' => 'storage-locations.table', 'title' => 'Batches per location', 'description' => 'The Batches column counts how many received batches sit in each location.', 'side' => 'top'],
]" />

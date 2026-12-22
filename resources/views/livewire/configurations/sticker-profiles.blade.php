<section class="w-full">
    @include('partials.configuration-heading', ['title' => __('Sticker Profiles'), 'subtitle' => __('Sticker sheet layouts in millimetres, used to print property tags')])

    <x-configurations.layout>

        <div class="mb-4 flex items-center justify-end gap-2">
            <flux:button size="sm" variant="primary" icon="plus" x-on:click="$flux.modal('sticker-profile-form').show(); $dispatch('add-sticker-profile')">
                Add Sticker Profile
            </flux:button>
        </div>

        <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" default-order />
        <flux:table class="stack-table transition-opacity"
            wire:loading.delay.class="opacity-60" wire:target="makeDefault,delete,sort">
            <flux:table.columns>
                <flux:table.column sortable :sorted="$sortBy === 'name'" :aria-sort="$sortBy === 'name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('name')">
                    Name
                </flux:table.column>
                <flux:table.column>Page</flux:table.column>
                <flux:table.column>Grid</flux:table.column>
                <flux:table.column>Tag Size</flux:table.column>
                <flux:table.column align="end">Prints</flux:table.column>
                <flux:table.column />
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->profiles as $profile)
                    <flux:table.row :key="$profile->id">
                        <flux:table.cell variant="strong">
                            <div class="flex flex-wrap items-center gap-2">
                                {{ $profile->name }}
                                @if ($profile->is_default)
                                    <flux:badge size="sm" color="green">Default</flux:badge>
                                @endif
                            </div>
                        </flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap tabular-nums">
                            {{ number_format((float) $profile->page_width_mm, 1) }} × {{ number_format((float) $profile->page_height_mm, 1) }} mm
                        </flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap">
                            {{ $profile->columns }} × {{ $profile->rows }}
                            <flux:text size="sm">{{ $profile->slots_per_sheet }} per sheet</flux:text>
                        </flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap tabular-nums">
                            {{ number_format((float) $profile->tag_width_mm, 1) }} × {{ number_format((float) $profile->tag_height_mm, 1) }} mm
                        </flux:table.cell>

                        <flux:table.cell align="end">{{ number_format((int) $profile->prints_count) }}</flux:table.cell>

                        <flux:table.cell align="end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom"
                                    aria-label="Actions for {{ $profile->name }}" />

                                <flux:menu>
                                    <flux:menu.item icon="pencil-square"
                                        x-on:click="$flux.modal('sticker-profile-form').show(); $dispatch('edit-sticker-profile', { id: {{ $profile->id }} })">
                                        Edit
                                    </flux:menu.item>

                                    @unless ($profile->is_default)
                                        <flux:menu.item icon="star" wire:click="makeDefault({{ $profile->id }})">
                                            Make default
                                        </flux:menu.item>
                                    @endunless

                                    <flux:menu.separator />

                                    {{-- The server refuses both cases; say why instead of offering a delete that fails --}}
                                    @if ($profile->is_default)
                                        <flux:menu.item icon="trash" disabled>Can't delete the default</flux:menu.item>
                                    @elseif ($profile->prints_count > 0)
                                        <flux:menu.item icon="trash" disabled>Can't delete: used for prints</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="trash" variant="danger"
                                            x-on:click="$dispatch('confirm-action', {
                                            title: 'Delete this sticker profile?',
                                            message: {{ \Illuminate\Support\Js::from($profile->name.' will be deleted. This cannot be undone.') }},
                                            confirmLabel: 'Delete sticker profile',
                                            cancelLabel: 'Keep sticker profile',
                                            destructive: true,
                                            run: () => $wire.delete({{ \Illuminate\Support\Js::from($profile->id) }}),
                                        })">
                                            Delete
                                        </flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6">
                            <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                                <flux:icon name="squares-2x2" variant="outline" class="size-8 text-zinc-400" />
                                <flux:heading size="sm">No sticker profiles</flux:heading>
                                <flux:text size="sm">Add the layout of the sticker sheets you print tags on.</flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <livewire:configurations.sticker-profile-form />
    </x-configurations.layout>
</section>

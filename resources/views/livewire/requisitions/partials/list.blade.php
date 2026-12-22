{{-- The requisition table, with the batch RIS print bar and the empty states. --}}
@if ($this->requests->isNotEmpty() || $selected !== [])
    @include('livewire.requisitions.partials.ris-print-bar')
@endif

<div x-on:ris-selection-changed.debounce.400ms="$wire.$commit()">
    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" default-order />
    <x-result-count :total="$this->requests->total()" />
    <flux:table :paginate="$this->requests" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60" wire:target="search,status,clearFilters,gotoPage,nextPage,previousPage,setPage,sort">
        <flux:table.columns>
            <flux:table.column class="w-8"><span class="sr-only">Select</span></flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'request_number'" :aria-sort="$sortBy === 'request_number' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('request_number')">
                Request No.
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'requester_name'" :aria-sort="$sortBy === 'requester_name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('requester_name')">
                Requested By
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'status'" :aria-sort="$sortBy === 'status' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('status')">
                Status
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'submitted_at'" :aria-sort="$sortBy === 'submitted_at' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('submitted_at')">
                Submitted
            </flux:table.column>
            <flux:table.column align="end">Items</flux:table.column>
            <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->requests as $request)
                @php
                    $office = $request->office ?: $request->designation;
                    $action = match (true) {
                        $request->status === \App\Enums\RequisitionStatus::Pending => ['label' => 'Review', 'icon' => 'clipboard-document-check', 'variant' => 'primary'],
                        in_array($request->status, \App\Livewire\Forms\IssuancesForm::RELEASABLE, true) => ['label' => 'Release', 'icon' => 'truck', 'variant' => 'primary'],
                        default => ['label' => 'View', 'icon' => 'eye', 'variant' => 'ghost'],
                    };
                    $risLabel = filled($request->ris_number) ? 'Print RIS '.$request->ris_number : 'Print RIS for '.$request->request_number;
                @endphp

                <flux:table.row :key="$request->id">
                    <flux:table.cell>
                        <flux:checkbox wire:model="selected" value="{{ $request->id }}"
                            x-on:change="$dispatch('ris-selection-changed')"
                            aria-label="Select {{ $request->request_number }}" />
                    </flux:table.cell>

                    <flux:table.cell variant="strong" class="whitespace-nowrap font-medium">
                        {{ $request->request_number }}
                        <flux:text size="sm" class="max-w-56 truncate font-normal" :title="$request->purpose">{{ $request->purpose }}</flux:text>
                    </flux:table.cell>

                    <flux:table.cell>
                        {{ $request->requester_name }}
                        @if ($office)
                            <flux:text size="sm" class="max-w-56 truncate" :title="$office">{{ $office }}</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>
                        <x-requisition-status :requisition="$request" :released="$request->items_sum_released_qty" />
                    </flux:table.cell>

                    <flux:table.cell class="whitespace-nowrap">
                        {{ $request->submitted_at?->format('M d, Y') }}
                        <flux:text size="sm">{{ $request->submitted_at?->diffForHumans() }}</flux:text>
                    </flux:table.cell>

                    <flux:table.cell align="end">{{ number_format($request->items_count) }}</flux:table.cell>

                    <flux:table.cell align="end" class="whitespace-nowrap">
                        <flux:tooltip :content="$risLabel">
                            <flux:button size="xs" variant="ghost" icon="printer" target="_blank"
                                :href="route('requisitions.ris', $request)" :aria-label="$risLabel" />
                        </flux:tooltip>

                        <flux:button size="xs" :variant="$action['variant']" :icon="$action['icon']"
                            x-on:click="$flux.modal('request-detail').show(); $wire.openRequest({{ $request->id }})"
                            aria-label="{{ $action['label'] }} {{ $request->request_number }}">
                            {{ $action['label'] }}
                        </flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="7">
                        <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                            <flux:icon name="clipboard-document-list" variant="outline" class="size-8 text-zinc-400" />

                            @if ((int) ($this->statusCounts['all'] ?? 0) === 0 && $search === '')
                                <flux:heading size="sm">No requests yet</flux:heading>
                                <flux:text size="sm">Requests submitted from the public welcome page appear here.</flux:text>
                            @else
                                <flux:heading size="sm">No requests match this filter</flux:heading>

                                {{-- Clearing returns to Needs action, so from an empty Needs action offer All instead. --}}
                                @if ($status === 'action' && $search === '')
                                    <flux:button size="sm" wire:click="$set('status', 'all')">Show all requests</flux:button>
                                @else
                                    <flux:button size="sm" icon="x-mark" wire:click="clearFilters">Clear filter</flux:button>
                                @endif
                            @endif
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>

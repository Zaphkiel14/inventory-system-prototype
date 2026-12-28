<flux:card variant="default">

    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Receiving</flux:heading>
            <flux:text class="mt-1">Manage incoming inventory item batches.</flux:text>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
            <flux:input aria-label="Search receipts" class="w-full sm:w-64" icon="magnifying-glass" size="sm" placeholder="Search receipts"
                wire:model.live.debounce.500ms="search" />
            <flux:select class="w-40" size="sm" wire:model.live="type" aria-label="Receipt type">
                <flux:select.option value="">All receipts</flux:select.option>
                <flux:select.option value="purchase">Purchases</flux:select.option>
                <flux:select.option value="donation">Donations</flux:select.option>
            </flux:select>
            <flux:modal.trigger name="create-receiving">
                <flux:button size="sm" variant="primary" icon="plus" x-on:click="$dispatch('receive-new')">Receive Stock</flux:button>
            </flux:modal.trigger>
            @livewire('inventory.receiving-create-form')
        </div>
    </div>

    @if ($this->supplierFilter !== null)
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <flux:text size="sm">Showing deliveries from</flux:text>
            <flux:badge size="sm" color="sky">
                {{ $this->supplierFilter->name }}
                <flux:badge.close class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="clearSupplier" aria-label="Show all suppliers" />
            </flux:badge>
        </div>
    @endif

    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" default-order />
    <x-result-count :total="$this->receipts->total()" />
    <flux:table :paginate="$this->receipts" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60" wire:target="search,type,gotoPage,nextPage,previousPage,setPage,sort">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'reference'" :aria-sort="$sortBy === 'reference' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('reference')">
                Reference No.
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'supplier'" :aria-sort="$sortBy === 'supplier' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('supplier')">
                Supplier
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'po_number'" :aria-sort="$sortBy === 'po_number' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('po_number')">
                PO No.
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'received_date'" :aria-sort="$sortBy === 'received_date' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('received_date')">
                Received Date
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'received_by'" :aria-sort="$sortBy === 'received_by' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('received_by')">
                Received By
            </flux:table.column>
            <flux:table.column>Batches</flux:table.column>
            <flux:table.column>Total Qty</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'status'" :aria-sort="$sortBy === 'status' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('status')">
                Status
            </flux:table.column>
            <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->receipts as $receipt)
            <flux:table.row :key="$receipt->id">
                <flux:table.cell variant="strong">
                    <div class="flex flex-wrap items-center gap-2">
                        {{ $receipt->reference_number }}
                        @if ($receipt->is_donation)
                            <flux:badge size="sm" color="sky">Donation</flux:badge>
                        @endif
                    </div>
                    @if ($receipt->parent_receipt_id)
                        <flux:text size="sm">↳ Follow-up of {{ $receipt->parent?->reference_number }}</flux:text>
                    @endif
                </flux:table.cell>
                <flux:table.cell>{{ $receipt->supplier?->name }}</flux:table.cell>
                <flux:table.cell variant="muted">{{ $receipt->purchase_order_number ?? '—' }}</flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    {{ $receipt->received_date->format('M d, Y') }}
                    <flux:text size="sm">{{ $receipt->received_date->format('h:i A') }}</flux:text>
                </flux:table.cell>
                <flux:table.cell variant="muted">{{ $receipt->receiver?->name ?? '—' }}</flux:table.cell>
                <flux:table.cell>{{ $receipt->inventory_batches_count }}</flux:table.cell>
                <flux:table.cell>{{ number_format($receipt->inventory_batches_sum_received_qty ?? 0) }}
                </flux:table.cell>
                <flux:table.cell>
                    @if ($receipt->status === \App\Enums\ReceiptStatus::Closed && $receipt->closed_reason)
                        <flux:tooltip :content="$receipt->closed_reason">
                            <flux:badge size="sm" :color="$receipt->status->color()">
                                {{ $receipt->status->label() }}
                            </flux:badge>
                        </flux:tooltip>
                    @elseif ($progress = ($this->progressByReceipt[$receipt->id] ?? null))
                        <flux:tooltip :content="number_format($progress['received']).' of '.number_format($progress['ordered']).' received'">
                            <flux:badge size="sm" :color="$receipt->status->color()">
                                {{ $receipt->status->label() }}
                            </flux:badge>
                        </flux:tooltip>
                    @else
                        <flux:badge size="sm" :color="$receipt->status->color()">
                            {{ $receipt->status->label() }}
                        </flux:badge>
                    @endif
                </flux:table.cell>
                <flux:table.cell align="end">
                    <flux:dropdown position="bottom" align="end">
                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal"
                            aria-label="Actions for {{ $receipt->reference_number }}" />

                        <flux:menu>
                            <flux:menu.item icon="eye" x-on:click="$flux.modal('view-receipt').show(); $wire.view({{ $receipt->id }})">
                                View details
                            </flux:menu.item>
                            <flux:menu.item icon="cube" wire:navigate
                                :href="route('inventory.stocks', ['receipt' => $receipt->id])">
                                View stock batches ({{ $receipt->inventory_batches_count }})
                            </flux:menu.item>
                            @php $isOpenRoot = $receipt->status === \App\Enums\ReceiptStatus::Partial && ! $receipt->parent_receipt_id; @endphp
                            @if ($receipt->isChainOpen() || $isOpenRoot)
                                <flux:menu.separator />
                            @endif
                            @if ($receipt->isChainOpen())
                                <flux:menu.item icon="truck" class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="receiveRemaining({{ $receipt->id }})">
                                    Receive remaining
                                </flux:menu.item>
                            @endif
                            @if ($isOpenRoot)
                                <flux:menu.item icon="x-circle" variant="danger" class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="confirmClose({{ $receipt->id }})">
                                    Close delivery…
                                </flux:menu.item>
                            @endif
                        </flux:menu>
                    </flux:dropdown>
                </flux:table.cell>
            </flux:table.row>
            @empty
            <flux:table.row>
                <flux:table.cell colspan="9">
                    <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                        <flux:icon name="inbox" variant="outline" class="size-8 text-zinc-400" />
                        <flux:heading size="sm">No receipts found</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">
                            Received stock will appear here.
                        </flux:text>
                    </div>
                </flux:table.cell>
            </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    {{-- Close a partial delivery early --}}
    <flux:modal name="close-delivery" class="w-[480px] max-w-[95vw]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg" level="2">Close delivery?</flux:heading>
                <flux:text class="mt-1">
                    The remaining quantities will no longer be expected. No stock changes.
                </flux:text>
            </div>

            <flux:textarea wire:model="closeReason" label="Reason" aria-required="true" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="closeDelivery">Close Delivery</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Receipt details (read-only) --}}
    <flux:modal name="view-receipt" class="w-[960px] max-w-[95vw]">
        <x-skeleton.modal wire:loading.block wire:target="view" :fields="4" :columns="2" :table="4" label="Loading receipt details…" />

        <div wire:loading.remove wire:target="view">
        @if ($viewed = $this->viewing)
            <div wire:key="view-receipt-{{ $viewed->id }}" wire:transition>
                @include('livewire.inventory.partials.receipt-details', ['viewed' => $viewed])
            </div>
        @endif
        </div>
    </flux:modal>
</flux:card>

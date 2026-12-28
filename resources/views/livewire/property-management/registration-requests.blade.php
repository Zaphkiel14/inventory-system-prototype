<flux:card variant="default"
    x-data="{ requestId: null, requestLabel: '', choice: 'ics:splv', reason: '' }"
    x-on:request-accepted.window="$flux.modal('accept-request').close()"
    x-on:property-document-saved.window="$wire.$refresh()"
    x-on:request-rejected.window="$flux.modal('reject-request').close(); reason = ''">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="1">Registration Requests</flux:heading>
                <flux:badge size="sm" color="amber">Experimental Feature</flux:badge>
            </div>
            <flux:text class="mt-1">
                ICT equipment that the maintenance system (PMSS) found without a record here. Accept a request to draft its
                <x-term-tip term="ICS" /> or <x-term-tip term="PAR" />, or reject it with a reason.
            </flux:text>
        </div>
        <flux:button icon="arrow-path" wire:click="fetchNewRequests" data-test="fetch-new-requests">
            Get new requests
        </flux:button>
    </div>

    @if ($arrivalChecksLeft > 0)
        <div wire:key="arrival-checks" wire:poll.3s="checkForArrivals" class="mb-4" role="status">
            <flux:text size="sm">Checking for new requests from PMSS…</flux:text>
        </div>
    @endif

    {{-- Filter --}}
    <div class="mb-4 grid gap-2 sm:grid-cols-3 lg:grid-cols-4">
        <flux:select wire:model.live="status" aria-label="Status">
            <flux:select.option value="">All statuses</flux:select.option>
            @foreach ($this->statusOptions as $value => $label)
                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" default-order />
    <x-result-count :total="$this->requests->total()" />
    <flux:table :paginate="$this->requests" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60"
        wire:target="fetchNewRequests,status,gotoPage,nextPage,previousPage,setPage,sort">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'created_at'" :aria-sort="$sortBy === 'created_at' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('created_at')">
                Received
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'description'" :aria-sort="$sortBy === 'description' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('description')">
                Description
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'property_number'" :aria-sort="$sortBy === 'property_number' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('property_number')">
                Claimed Property No.
            </flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'custodian'" :aria-sort="$sortBy === 'custodian' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('custodian')">
                Custodian
            </flux:table.column>
            <flux:table.column>Location</flux:table.column>
            <flux:table.column>PMSS Type</flux:table.column>
            <flux:table.column sortable :sorted="$sortBy === 'status'" :aria-sort="$sortBy === 'status' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('status')">
                Status
            </flux:table.column>
            <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->requests as $request)
                @php
                    $details = collect([
                        $request->brand,
                        $request->model,
                        filled($request->serial_number) ? 'SN '.$request->serial_number : null,
                    ])->filter()->implode(' · ');
                    $documentId = $request->line?->property_document_id;
                    $label = $request->description ?: 'this request';
                @endphp

                <flux:table.row :key="'request-'.$request->id">
                    <flux:table.cell class="whitespace-nowrap">{{ $request->created_at?->format('M d, Y') }}</flux:table.cell>

                    <flux:table.cell variant="strong" class="min-w-48 max-w-72 whitespace-normal">
                        {{ $request->description ?: '—' }}
                        @if ($details !== '')
                            <flux:text size="sm" class="break-words font-normal">{{ $details }}</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell class="whitespace-nowrap font-mono">{{ $request->property_number_claimed ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="min-w-40 max-w-56 whitespace-normal">{{ $request->custodian_name ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="min-w-40 max-w-64 whitespace-normal">{{ $request->location_text ?: '—' }}</flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap font-mono">{{ $request->equipment_type_code ?: '—' }}</flux:table.cell>

                    <flux:table.cell class="min-w-32 whitespace-normal">
                        <flux:badge size="sm" :color="$request->status->color()">{{ $request->status->label() }}</flux:badge>
                        @if (! $request->isPending())
                            <flux:text size="sm" class="mt-1">
                                {{ $request->reviewer?->name ? 'by '.$request->reviewer->name : '' }}
                                {{ $request->reviewed_at?->format('M d, Y') }}
                            </flux:text>
                        @endif
                        @if (filled($request->reason))
                            <flux:text size="sm" class="mt-1 max-w-56 break-words">{{ $request->reason }}</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell align="end" class="whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1">
                            @if ($request->isPending())
                                <flux:button size="xs" variant="primary" icon="check"
                                    aria-label="Accept {{ $label }}"
                                    x-on:click="requestId = {{ (int) $request->id }}; requestLabel = @js($label); choice = 'ics:splv'; $wire.inventoryItemId = '{{ $request->inventory_item_id }}'; $flux.modal('accept-request').show()">
                                    Accept
                                </flux:button>
                                <flux:button size="xs" variant="ghost" icon="x-mark"
                                    aria-label="Reject {{ $label }}"
                                    x-on:click="requestId = {{ (int) $request->id }}; requestLabel = @js($label); reason = ''; $flux.modal('reject-request').show()">
                                    Reject
                                </flux:button>
                            @elseif ($documentId)
                                <flux:button size="xs" variant="ghost" icon="pencil-square"
                                    aria-label="Open the document for {{ $label }}"
                                    x-on:click="$flux.modal('property-document-editor').show(); $dispatch('edit-property-document', { id: {{ (int) $documentId }} })">
                                    Open document
                                </flux:button>
                            @endif
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="8">
                        <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                            <flux:icon name="inbox" variant="outline" class="size-8 text-zinc-400" />
                            <flux:heading size="sm">No registration requests</flux:heading>
                            <flux:text size="sm">
                                @if ($status === 'pending')
                                    Nothing is waiting for review. New requests from PMSS appear here.
                                @else
                                    No requests match this status.
                                @endif
                            </flux:text>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    {{-- Accept: choose the document and the inventory item --}}
    <flux:modal name="accept-request" class="w-[520px] max-w-[95vw]">
        <div class="space-y-6">
            <div class="pr-8">
                <flux:heading size="lg" level="2">Accept this request</flux:heading>
                <flux:text class="mt-1">
                    A draft is created for <span class="font-medium" x-text="requestLabel"></span> and opens in the editor.
                </flux:text>
            </div>

            <flux:error name="request" />

            <flux:field>
                <flux:label>Document</flux:label>
                <flux:select x-model="choice" aria-label="Document to draft" aria-required="true">
                    <flux:select.option value="ics:splv">ICS · Low value (SPLV)</flux:select.option>
                    <flux:select.option value="ics:sphv">ICS · High value (SPHV)</flux:select.option>
                    <flux:select.option value="par">PAR · Property Acknowledgment Receipt</flux:select.option>
                </flux:select>
                <flux:error name="type" />
                <flux:error name="icsClass" />
            </flux:field>

            <x-searchable-select wire:model="inventoryItemId" label="Inventory item" required
                placeholder="Search ICT items" :options="$this->itemOptions" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:loading.attr="disabled" wire:target="accept"
                    x-on:click="const [type, icsClass] = choice.split(':'); $wire.accept(requestId, type, icsClass ?? null, Number($wire.inventoryItemId) || 0)">
                    <span wire:loading.remove wire:target="accept">Create draft</span>
                    <span wire:loading wire:target="accept">Creating…</span>
                </flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Reject: a reason is required --}}
    <flux:modal name="reject-request" class="w-[520px] max-w-[95vw]">
        <div class="space-y-6">
            <div class="pr-8">
                <flux:heading size="lg" level="2">Reject this request</flux:heading>
                <flux:text class="mt-1">
                    <span class="font-medium" x-text="requestLabel"></span> will be marked rejected. The reason is kept in the audit log.
                </flux:text>
            </div>

            <flux:error name="request" />

            <flux:field>
                <flux:label>Reason</flux:label>
                <flux:textarea x-model="reason" rows="3" placeholder="Why is this request being rejected? (at least 5 characters)" aria-required="true" />
                <flux:error name="reason" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:loading.attr="disabled" wire:target="reject"
                    x-on:click="$wire.reject(requestId, reason)">
                    <span wire:loading.remove wire:target="reject">Reject request</span>
                    <span wire:loading wire:target="reject">Rejecting…</span>
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <livewire:property-management.property-document-editor />
</flux:card>

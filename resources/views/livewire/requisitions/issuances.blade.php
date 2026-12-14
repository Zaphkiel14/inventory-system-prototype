<flux:card variant="default">

    <div class="mb-4">
        <div class="flex flex-wrap items-center gap-2">
            <flux:heading size="xl" level="2">Requisition Issuance</flux:heading>
            @if ($this->releasableCount > 0)
                <flux:badge size="sm" color="sky">{{ number_format($this->releasableCount) }} to release</flux:badge>
            @endif
        </div>
        <flux:text class="mt-1">
            Release approved quantities. Stock is drawn from batches automatically — FEFO for items with an expiry date, FIFO for everything else.
        </flux:text>
    </div>

    {{-- After a release: the release auto-created ICS/PAR drafts for its property units; link to them so they can be finalized --}}
    <div wire:key="property-drafts-callout" wire:ignore x-data="{ drafts: 0, issuanceId: null, opening: false }"
        x-on:stock-issued.window="drafts = Number($event.detail?.propertyDrafts ?? 0); issuanceId = $event.detail?.issuanceId ?? null">
        <div x-cloak x-show="drafts > 0" class="mb-4">
            <flux:callout icon="document-text" color="sky">
                <flux:callout.heading>
                    <span x-text="drafts === 1 ? '1 ICS/PAR draft created' : drafts + ' ICS/PAR drafts created'"></span>
                </flux:callout.heading>
                <flux:callout.text>
                    Fill in the document and property numbers, then finalize to queue the property tags.
                </flux:callout.text>

                <x-slot name="actions">
                    <flux:button size="sm" variant="primary" icon:trailing="arrow-right"
                        loading wire:target="draftPropertyDocuments"
                        x-bind:disabled="opening || ! issuanceId"
                        x-on:click="opening = true; $wire.draftPropertyDocuments(issuanceId).finally(() => opening = false)">
                        Open drafts
                    </flux:button>
                </x-slot>

                <x-slot name="controls">
                    <flux:button icon="x-mark" variant="ghost" size="sm" x-on:click="drafts = 0"
                        aria-label="Dismiss" />
                </x-slot>
            </flux:callout>
        </div>
    </div>

    {{-- Toolbar --}}
    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search requests and issuances" icon="magnifying-glass" size="sm"
                placeholder="Search request no., issuance no., purpose, item, requester, receiver"
                wire:model.live.debounce.500ms="search" />
        </div>

        <flux:select aria-label="Filter by status" size="sm" class="md:w-48" wire:model.live="status">
            <flux:select.option value="releasable">Ready to release</flux:select.option>
            @foreach ($this->stages() as $option)
                <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
            @endforeach
            <flux:select.option value="">All</flux:select.option>
        </flux:select>
    </div>

    @if ($this->requests->isNotEmpty() || $selected !== [])
        @include('livewire.requisitions.partials.ris-print-bar')
    @endif

    <div x-on:ris-selection-changed.debounce.400ms="$wire.$commit()">
        <flux:table :paginate="$this->requests" class="transition-opacity"
            wire:loading.delay.class="opacity-60" wire:target="search,status,gotoPage,nextPage,previousPage,setPage">
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">Select</span></flux:table.column>
                <flux:table.column>Request No.</flux:table.column>
                <flux:table.column>Requested By</flux:table.column>
                <flux:table.column>Approved</flux:table.column>
                <flux:table.column>Purpose</flux:table.column>
                <flux:table.column align="end">Items</flux:table.column>
                <flux:table.column align="end">Approved Qty</flux:table.column>
                <flux:table.column align="end">Released</flux:table.column>
                <flux:table.column align="end">Outstanding</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->requests as $request)
                    @php $releasable = in_array($request->status, \App\Livewire\Forms\IssuancesForm::RELEASABLE, true); @endphp

                    <flux:table.row :key="$request->id">
                        <flux:table.cell>
                            <flux:checkbox wire:model="selected" value="{{ $request->id }}"
                                x-on:change="$dispatch('ris-selection-changed')"
                                aria-label="Select {{ $request->request_number }}" />
                        </flux:table.cell>

                        <flux:table.cell variant="strong" class="whitespace-nowrap font-medium">
                            {{ $request->request_number }}
                        </flux:table.cell>

                        <flux:table.cell>{{ $request->requester_name }}</flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap">
                            {{ $request->latestApproval?->decided_at?->format('M d, Y') ?? '—' }}
                            <flux:text size="sm">{{ $request->latestApproval?->decided_at?->diffForHumans() }}</flux:text>
                        </flux:table.cell>

                        <flux:table.cell class="max-w-56">
                            <flux:text class="truncate" :title="$request->purpose">{{ $request->purpose }}</flux:text>
                        </flux:table.cell>

                        <flux:table.cell align="end">{{ number_format($request->items_count) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ number_format((int) $request->items_sum_approved_qty) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ number_format((int) $request->items_sum_released_qty) }}</flux:table.cell>
                        <flux:table.cell align="end" variant="strong">{{ number_format((int) $request->items_sum_outstanding_qty) }}</flux:table.cell>

                        <flux:table.cell>
                            <x-requisition-status :requisition="$request" :released="$request->items_sum_released_qty" />
                        </flux:table.cell>

                        <flux:table.cell align="end" class="whitespace-nowrap">
                            @php $risLabel = filled($request->ris_number) ? 'Print RIS '.$request->ris_number : 'Print RIS for '.$request->request_number; @endphp
                            <flux:tooltip :content="$risLabel">
                                <flux:button size="xs" variant="ghost" icon="printer" target="_blank"
                                    :href="route('requisitions.ris', $request)"
                                    :aria-label="$risLabel" />
                            </flux:tooltip>

                            @if ($releasable)
                                <flux:button size="xs" variant="primary" icon="truck" x-on:click="$flux.modal('release-request').show(); $wire.open({{ $request->id }})">
                                    Release
                                </flux:button>
                            @else
                                <flux:button size="xs" variant="ghost" icon="eye" x-on:click="$flux.modal('release-request').show(); $wire.open({{ $request->id }})">
                                    View
                                </flux:button>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="11">
                            <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                                <flux:icon name="truck" variant="outline" class="size-8 text-zinc-400" />
                                <flux:heading size="sm">
                                    {{ $status === 'releasable' && $search === '' ? 'Nothing waiting to be released' : 'No requests found' }}
                                </flux:heading>
                                <flux:text size="sm">
                                    {{ $status === 'releasable' && $search === '' ? 'Approved requests will appear here.' : 'Try a different search or filter.' }}
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    {{-- Release / history modal --}}
    <flux:modal name="release-request" class="w-[1100px] max-w-[95vw]" wire:close="dismissRelease">
        <x-skeleton.modal wire:loading.block wire:target="open" :fields="2" :columns="2" :table="4" label="Loading request…" />

        <div wire:loading.remove wire:target="open">
        @if ($releasing = $this->releasing)
            @php $releasable = in_array($releasing->status, \App\Livewire\Forms\IssuancesForm::RELEASABLE, true); @endphp

            <div class="space-y-6" wire:key="release-request-{{ $releasing->id }}" wire:transition>
                <div class="pr-8">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading size="lg">{{ $releasing->request_number }}</flux:heading>
                        <x-requisition-status :requisition="$releasing" :released="$releasing->items->sum('released_qty')" />
                    </div>
                    <flux:text class="mt-1">
                        Requested by {{ $releasing->requester_name }}
                        · Approved by {{ $releasing->latestApproval?->decidedBy?->name ?? '—' }}
                        on {{ $releasing->latestApproval?->decided_at?->format('M d, Y h:i A') ?? '—' }}
                    </flux:text>
                </div>

                @include('livewire.requisitions.partials.requester-details', ['requisition' => $releasing])

                <x-requisition-closed-note :requisition="$releasing" />

                @error('form.requisition_id')
                    <flux:callout icon="exclamation-triangle" color="red">
                        <flux:callout.text>{{ $message }}</flux:callout.text>
                    </flux:callout>
                @enderror

                {{-- Lines --}}
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Item</flux:table.column>
                        <flux:table.column align="end">Requested</flux:table.column>
                        <flux:table.column align="end">Approved</flux:table.column>
                        <flux:table.column align="end">Released</flux:table.column>
                        <flux:table.column align="end">Outstanding</flux:table.column>
                        @if ($releasable)
                            <flux:table.column align="end">On Hand</flux:table.column>
                            <flux:table.column align="end" class="w-36">Release Now</flux:table.column>
                            <flux:table.column>Drawn From</flux:table.column>
                        @endif
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($releasing->items as $line)
                            @php
                                $item = $line->inventoryItem;
                                $plan = $this->preview[$line->id] ?? null;
                            @endphp

                            <flux:table.row :key="'release-line-'.$line->id">
                                <flux:table.cell class="min-w-40 whitespace-normal">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <flux:text variant="strong" class="font-medium">{{ $item?->name ?? '—' }}</flux:text>
                                        @if ($item)
                                            <flux:badge size="sm" color="zinc">{{ \App\Services\Inventory\BatchAllocator::methodFor($item) }}</flux:badge>
                                        @endif
                                    </div>
                                    <flux:text size="sm">{{ $item?->item_code }} · {{ $item?->unit }}</flux:text>
                                </flux:table.cell>

                                <flux:table.cell align="end">{{ number_format($line->requested_qty) }}</flux:table.cell>
                                <flux:table.cell align="end">{{ number_format((int) $line->approved_qty) }}</flux:table.cell>
                                <flux:table.cell align="end">{{ number_format($line->released_qty) }}</flux:table.cell>
                                <flux:table.cell align="end" variant="strong">{{ number_format($line->outstanding_qty) }}</flux:table.cell>

                                @if ($releasable)
                                    @php $onHand = $this->onHand[$line->inventory_item_id] ?? 0; @endphp

                                    <flux:table.cell align="end">
                                        <flux:text inline :color="$onHand < $line->outstanding_qty ? 'amber' : null">
                                            {{ number_format($onHand) }}
                                        </flux:text>
                                    </flux:table.cell>

                                    <flux:table.cell align="end">
                                        @if ($line->outstanding_qty > 0)
                                            <flux:input type="number" size="sm" min="0"
                                                max="{{ min($line->outstanding_qty, $onHand) }}"
                                                wire:model.live.debounce.400ms="form.release.{{ $line->id }}"
                                                aria-label="Quantity to release for {{ $item?->name }}" />
                                        @else
                                            <flux:text inline size="sm">Complete</flux:text>
                                        @endif
                                    </flux:table.cell>

                                    <flux:table.cell class="min-w-44 whitespace-normal">
                                        @if ($plan)
                                            <div class="space-y-1">
                                                @foreach ($plan['allocations'] as $allocation)
                                                    <flux:text size="sm">
                                                        <flux:text inline size="sm" variant="strong">{{ number_format($allocation['quantity']) }}</flux:text>
                                                        from {{ $allocation['batch']->batch_number ?? '—' }}
                                                        @if ($allocation['batch']->expiration_date)
                                                            · exp {{ $allocation['batch']->expiration_date->format('M d, Y') }}
                                                        @endif
                                                    </flux:text>
                                                @endforeach

                                                @if ($plan['shortfall'] > 0)
                                                    <flux:text size="sm" color="red" wire:transition>
                                                        Short by {{ number_format($plan['shortfall']) }}
                                                    </flux:text>
                                                @endif
                                            </div>
                                        @else
                                            <flux:text inline size="sm">—</flux:text>
                                        @endif
                                    </flux:table.cell>
                                @endif
                            </flux:table.row>

                        @endforeach
                    </flux:table.rows>
                </flux:table>

                {{-- Line details, outside the table so nothing here is forced onto one line:
                     RIS remarks per line, then brand, model and serial per physical unit of property items --}}
                @if ($releasable)
                    <div class="space-y-3">
                        <div>
                            <flux:heading>Line details</flux:heading>
                            <flux:text size="sm">
                                RIS remarks for each line. Property items also need the brand, model and serial of
                                each unit; these go on the ICS or PAR.
                            </flux:text>
                        </div>

                        @foreach ($releasing->items as $line)
                            @php
                                $item = $line->inventoryItem;
                                $unitRows = $form->units[$line->id] ?? [];
                                $lineError = $errors->first('form.units.'.$line->id);
                            @endphp

                            <div wire:key="release-units-{{ $line->id }}"
                                class="min-w-0 space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:text variant="strong" class="font-medium">{{ $item?->name ?? '—' }}</flux:text>
                                    @if ($unitRows !== [])
                                        <flux:badge size="sm" color="zinc">
                                            {{ count($unitRows) }} {{ \Illuminate\Support\Str::plural('unit', count($unitRows)) }} to release
                                        </flux:badge>
                                    @endif
                                </div>

                                <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                                    <flux:label class="shrink-0">RIS Remarks</flux:label>
                                    <flux:input size="sm" class="sm:max-w-md" wire:model="form.issue_remarks.{{ $line->id }}"
                                        placeholder="Optional"
                                        aria-label="RIS remarks for {{ $item?->name }}" />
                                </div>

                                @if ($lineError)
                                    <flux:callout icon="exclamation-triangle" color="red">
                                        <flux:callout.heading>{{ $item?->name }}: stock changed</flux:callout.heading>
                                        <flux:callout.text>{{ $lineError }}</flux:callout.text>
                                    </flux:callout>
                                @endif

                                @if ($unitRows !== [])
                                    <div class="space-y-2">
                                        @foreach ($unitRows as $i => $unit)
                                            @php $class = \App\Enums\PropertyClass::tryFrom((string) ($unit['property_class'] ?? '')); @endphp

                                            <div wire:key="unit-{{ $line->id }}-{{ $i }}"
                                                class="space-y-2 rounded-md bg-zinc-50 p-3 dark:bg-white/5">
                                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                                    <flux:text size="sm" variant="strong">Unit {{ $i + 1 }}</flux:text>
                                                    <flux:text size="sm" class="tabular-nums">
                                                        ₱{{ number_format((float) ($unit['unit_cost'] ?? 0), 2) }}
                                                    </flux:text>
                                                    @if ($class)
                                                        <flux:badge size="sm" :color="$class->color()">{{ $class->label() }}</flux:badge>
                                                    @endif
                                                </div>

                                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                                    <flux:input size="sm" placeholder="Brand"
                                                        wire:model="form.units.{{ $line->id }}.{{ $i }}.brand"
                                                        aria-label="Brand, unit {{ $i + 1 }} of {{ $item?->name }}" />

                                                    <flux:input size="sm" placeholder="Model"
                                                        wire:model="form.units.{{ $line->id }}.{{ $i }}.model"
                                                        aria-label="Model, unit {{ $i + 1 }} of {{ $item?->name }}" />

                                                    <flux:input size="sm" placeholder="Serial no." class:input="font-mono"
                                                        wire:model="form.units.{{ $line->id }}.{{ $i }}.serial_number"
                                                        aria-label="Serial number, unit {{ $i + 1 }} of {{ $item?->name }}" />
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Previous issuances: collapsed while releasing, so the release form and its footer come last --}}
                @if ($releasing->stockIssuances->isNotEmpty())
                    <details wire:ignore.self @if (! $releasable) open @endif
                        class="group rounded-lg border border-zinc-200 dark:border-zinc-700">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 text-sm font-medium text-zinc-800 dark:text-white [&::-webkit-details-marker]:hidden">
                            Issuance History ({{ $releasing->stockIssuances->count() }})
                            <flux:icon name="chevron-down" variant="micro" class="text-zinc-400 transition-transform group-open:rotate-180" />
                        </summary>

                        <div class="space-y-3 border-t border-zinc-200 p-4 dark:border-zinc-700">
                            @foreach ($releasing->stockIssuances as $issuance)
                                <flux:card size="sm" wire:key="issuance-{{ $issuance->id }}" class="space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <flux:text variant="strong" class="font-medium">{{ $issuance->issuance_number }}</flux:text>
                                        <flux:text size="sm">
                                            {{ $issuance->released_at?->format('M d, Y h:i A') }}
                                            · Released by {{ $issuance->released_by ?: '—' }}
                                            · Received by {{ $issuance->received_by ?: '—' }}
                                        </flux:text>
                                    </div>

                                    <flux:table>
                                        <flux:table.columns>
                                            <flux:table.column>Item</flux:table.column>
                                            <flux:table.column align="end">Released</flux:table.column>
                                            <flux:table.column>Batches</flux:table.column>
                                        </flux:table.columns>
                                        <flux:table.rows>
                                            @foreach ($issuance->stockIssuanceItems as $issued)
                                                <flux:table.row :key="'issued-'.$issued->id">
                                                    <flux:table.cell>{{ $issued->requisitionItem?->inventoryItem?->name ?? '—' }}</flux:table.cell>
                                                    <flux:table.cell align="end" variant="strong">{{ number_format($issued->released_qty) }}</flux:table.cell>
                                                    <flux:table.cell>
                                                        @foreach ($issued->batches as $drawn)
                                                            <flux:text size="sm">
                                                                {{ number_format($drawn->quantity) }} from
                                                                {{ $drawn->inventoryBatch?->batch_number ?? '—' }}
                                                                · Lot {{ $drawn->inventoryBatch?->lot_number ?? '—' }}
                                                                @if ($drawn->inventoryBatch?->expiration_date)
                                                                    · exp {{ $drawn->inventoryBatch->expiration_date->format('M d, Y') }}
                                                                @endif
                                                            </flux:text>
                                                        @endforeach
                                                    </flux:table.cell>
                                                </flux:table.row>
                                            @endforeach
                                        </flux:table.rows>
                                    </flux:table>

                                    @if ($issuance->remarks)
                                        <flux:text size="sm">{{ $issuance->remarks }}</flux:text>
                                    @endif
                                </flux:card>
                            @endforeach
                        </div>
                    </details>
                @endif

                @if ($releasable)
                    <flux:error name="form.release" :deep="false" />

                    {{-- Row by row on sm+ so the designations line up; received pair first on phones --}}
                    <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2">
                        <flux:input wire:model="form.received_by" label="Received By"
                            placeholder="Person collecting the items" />
                        <flux:input :value="auth()->user()?->name" label="Released By" readonly
                            description:trailing="Recorded as the signed-in user." field:class="order-1 sm:order-none" />
                        <flux:input wire:model="form.received_by_designation" label="Received By Designation"
                            placeholder="e.g. Nurse III" />
                        <flux:input wire:model="form.released_by_designation" label="Released By Designation"
                            placeholder="e.g. Supply Officer II" field:class="order-2 sm:order-none" />
                    </div>

                    <flux:textarea wire:model="form.remarks" label="Remarks" rows="2" placeholder="Optional" />

                    <flux:separator variant="subtle" />

                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <flux:button variant="ghost" icon="archive-box-x-mark" class="me-auto text-red-600! dark:text-red-400!"
                            wire:click="confirmClose({{ $releasing->id }})">
                            Close remaining balance
                        </flux:button>

                        <flux:modal.close>
                            <flux:button variant="ghost">Cancel</flux:button>
                        </flux:modal.close>

                        <flux:button variant="primary" icon="truck" wire:click="confirmRelease">
                            Release Items
                        </flux:button>
                    </div>
                @endif

                @unless ($releasable)
                    <div class="flex justify-end">
                        <flux:modal.close>
                            <flux:button variant="ghost">Close</flux:button>
                        </flux:modal.close>
                    </div>
                @endunless
            </div>
        @endif
        </div>
    </flux:modal>

    {{-- Close remaining balance (replaces the release modal) --}}
    <flux:modal name="close-balance" class="w-[520px] max-w-[95vw]" :dismissible="false" :escapable="false">
        @if ($closing = $this->closing)
            <form wire:submit="closeRemaining" class="space-y-6" wire:key="close-balance-{{ $closing->id }}">
                <div class="pr-8">
                    <flux:heading size="lg">Close the balance of {{ $closing->request_number }}?</flux:heading>
                    <flux:text class="mt-1">Requested by {{ $closing->requester_name }}</flux:text>
                </div>

                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.text>
                        The remaining quantities will be released back to free stock. No stock is issued. This can't be undone.
                    </flux:callout.text>
                </flux:callout>

                <div class="divide-y divide-zinc-800/10 rounded-lg border border-zinc-800/10 dark:divide-white/10 dark:border-white/10">
                    @foreach ($closing->items->where('outstanding_qty', '>', 0) as $line)
                        <div class="flex items-start justify-between gap-4 px-4 py-3" wire:key="close-line-{{ $line->id }}">
                            <flux:text variant="strong" class="min-w-0 font-medium">{{ $line->inventoryItem?->name ?? '—' }}</flux:text>
                            <flux:text class="shrink-0 tabular-nums">
                                {{ number_format($line->outstanding_qty) }} {{ $line->inventoryItem?->unit }} outstanding
                            </flux:text>
                        </div>
                    @endforeach
                </div>

                <flux:textarea wire:model="form.close_reason" label="Reason" rows="3" maxlength="1000"
                    description="The requester sees this in the email and on the tracking page." />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">Cancel</flux:button>
                    </flux:modal.close>

                    <flux:button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="closeRemaining">
                        Close balance
                    </flux:button>
                </div>
            </form>
        @endif
    </flux:modal>

    {{-- Release confirmation (opens on top of the release modal) --}}
    <flux:modal name="confirm-release" class="w-[520px] max-w-[95vw]">
        @if ($confirming = $this->releasing)
            @php
                $lines = $confirming->items->filter(fn ($line) => (int) ($form->release[$line->id] ?? 0) > 0);
            @endphp

            <div class="space-y-6">
                <div class="pr-8">
                    <flux:heading size="lg">Release items for {{ $confirming->request_number }}?</flux:heading>
                    <flux:text class="mt-1">
                        Stock will be deducted from the batches below. This can't be undone.
                    </flux:text>
                </div>

                @if ($lines->isNotEmpty())
                    <div class="divide-y divide-zinc-800/10 rounded-lg border border-zinc-800/10 dark:divide-white/10 dark:border-white/10">
                        @foreach ($lines as $line)
                            @php $plan = $this->preview[$line->id] ?? null; @endphp

                            <div class="flex items-start justify-between gap-4 px-4 py-3" wire:key="confirm-line-{{ $line->id }}">
                                <div class="min-w-0">
                                    <flux:text variant="strong" class="font-medium">{{ $line->inventoryItem?->name ?? '—' }}</flux:text>
                                    @foreach ($plan['allocations'] ?? [] as $allocation)
                                        <flux:text size="sm">
                                            {{ number_format($allocation['quantity']) }} from {{ $allocation['batch']->batch_number ?? '—' }}
                                            @if ($allocation['batch']->expiration_date)
                                                · exp {{ $allocation['batch']->expiration_date->format('M d, Y') }}
                                            @endif
                                        </flux:text>
                                    @endforeach
                                    @if (($plan['shortfall'] ?? 0) > 0)
                                        <flux:text size="sm" color="red">Short by {{ number_format($plan['shortfall']) }}</flux:text>
                                    @endif
                                </div>

                                <flux:text variant="strong" class="shrink-0 font-medium tabular-nums">
                                    {{ number_format((int) $form->release[$line->id]) }}
                                    <flux:text inline size="sm">{{ $line->inventoryItem?->unit }}</flux:text>
                                </flux:text>
                            </div>
                        @endforeach
                    </div>
                @else
                    <flux:callout icon="exclamation-triangle" color="amber">
                        <flux:callout.text>No quantities entered. Enter a quantity for at least one item.</flux:callout.text>
                    </flux:callout>
                @endif

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <flux:text size="sm">Received By</flux:text>
                        <flux:text variant="strong">{{ $form->received_by }}</flux:text>
                        @if (filled($form->received_by_designation))
                            <flux:text size="sm">{{ $form->received_by_designation }}</flux:text>
                        @endif
                    </div>
                    <div>
                        <flux:text size="sm">Released By</flux:text>
                        <flux:text variant="strong">{{ auth()->user()?->name }}</flux:text>
                        @if (filled($form->released_by_designation))
                            <flux:text size="sm">{{ $form->released_by_designation }}</flux:text>
                        @endif
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Go Back</flux:button>
                    </flux:modal.close>

                    <flux:button variant="primary" icon="truck" wire:click="release"
                        x-on:click="$flux.modal('confirm-release').close()"
                        :disabled="$lines->isEmpty()">
                        Confirm Release
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</flux:card>

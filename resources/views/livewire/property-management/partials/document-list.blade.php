{{--
Shared list for the ICS and PAR pages (PropertyDocumentList components).
Expects: $isIcs (bool), $heading, $intro, $numberLabel.
--}}
@php
    $columnCount = $isIcs ? 11 : 10;
    $renewalSoon = today()->addDays(\App\Livewire\PropertyManagement\PropertyDocumentList::RENEWAL_WINDOW_DAYS);
@endphp

<flux:card variant="default"
    x-data="{ pdfUrl: null, pdfSelection: null }"
    x-on:open-pdf.window="pdfUrl = $event.detail.url; pdfSelection = JSON.stringify($wire.selected); window.open($event.detail.url, '_blank')">
    <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
        <div>
            <flux:heading size="xl" level="1">{{ $heading }}</flux:heading>
            <flux:text class="mt-1">{{ $intro }}</flux:text>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($isIcs)
                @foreach ($this->icsClassOptions as $class => $label)
                    <flux:button size="sm" icon="plus" :variant="$loop->first ? 'primary' : 'filled'"
                        x-on:click="$flux.modal('property-document-editor').show(); $dispatch('create-property-document', { type: 'ics', icsClass: {{ \Illuminate\Support\Js::from($class) }} })">
                        New {{ strtoupper($class) }} ICS
                    </flux:button>
                @endforeach
            @else
                <flux:button size="sm" icon="plus" variant="primary"
                    x-on:click="$flux.modal('property-document-editor').show(); $dispatch('create-property-document', { type: 'par', icsClass: null })">
                    New PAR
                </flux:button>
            @endif
        </div>
    </div>

    @if (session('property-documents-drafted'))
        <flux:callout icon="document-check" color="sky" class="mb-4">
            <flux:callout.text>{{ session('property-documents-drafted') }}</flux:callout.text>
        </flux:callout>
    @endif

    {{-- Toolbar --}}
    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search documents" icon="magnifying-glass" size="sm"
                placeholder="Search {{ $numberLabel }}, property no., serial, item, accountable person, office, RIS no., fund cluster"
                wire:model.live.debounce.500ms="search" />
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <flux:select aria-label="Filter by status" size="sm" class="md:w-44" wire:model.live="status">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach ($this->statusOptions as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:switch wire:model.live="renewalDue" label="Renewal Due Within 30 Days" align="left" />
        </div>
    </div>

    @if ($issuance)
        <div class="mb-4">
            <flux:badge color="sky" size="sm">
                From issuance #{{ $issuance }}
                <flux:badge.close class="data-loading:opacity-50 data-loading:pointer-events-none" wire:click="clearIssuance" aria-label="Show all documents" />
            </flux:badge>
        </div>
    @endif

    {{-- Selection bar for batch printing; only numbered documents can be ticked. The selection is owned by the
         browser (deferred wire:model) so quick ticks never get morphed away; the count and buttons read it live,
         and any wire:click sends it along with the call. --}}
    <div class="mb-4 space-y-2">
        <div class="flex flex-wrap items-center gap-2">
            <flux:text size="sm" aria-live="polite">
                <span class="font-medium text-zinc-800 dark:text-white" x-text="$wire.selected.length.toLocaleString()">{{ number_format(count($selected)) }}</span> selected
            </flux:text>
            <flux:button size="xs" variant="ghost" wire:click="selectPage">Select page</flux:button>
            <flux:button size="xs" variant="ghost" wire:click="selectAllMatching">Select all matching</flux:button>
            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="clearSelection"
                x-show="$wire.selected.length > 0" x-cloak>Clear</flux:button>

            <div class="flex flex-wrap items-center gap-3 sm:ms-auto">
                <flux:text size="sm">Up to {{ \App\Livewire\PropertyManagement\PropertyDocumentList::MAX_SELECTION }} documents or {{ number_format(\App\Livewire\PropertyManagement\PropertyDocumentList::MAX_BATCH_LINES) }} lines per batch</flux:text>
                <flux:button size="sm" icon="printer" wire:click="printSelected"
                    x-bind:disabled="$wire.selected.length === 0">
                    Print selected
                </flux:button>
            </div>
        </div>

        <flux:error name="selected" />

        {{-- Hidden once the selection no longer matches the set the PDF was made from. --}}
        <template x-if="pdfUrl && pdfSelection === JSON.stringify($wire.selected)">
            <flux:text size="sm">
                PDF didn't open? <a x-bind:href="pdfUrl" target="_blank" rel="noopener" class="font-medium underline">Open it here</a>.
            </flux:text>
        </template>
    </div>

    <div x-on:document-selection-changed.debounce.400ms="$wire.$commit()">
        <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
        <x-result-count :total="$this->documents->total()" />
        <flux:table :paginate="$this->documents" class="stack-table transition-opacity"
            wire:loading.delay.class="opacity-60"
            wire:target="search,status,renewalDue,sort,clearIssuance,gotoPage,nextPage,previousPage,setPage">
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">Select</span></flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'document_number'" :aria-sort="$sortBy === 'document_number' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('document_number')">
                    {{ $numberLabel }}
                </flux:table.column>
                @if ($isIcs)
                    <flux:table.column sortable :sorted="$sortBy === 'classification'" :aria-sort="$sortBy === 'classification' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                        wire:click="sort('classification')">
                        Class
                    </flux:table.column>
                @endif
                <flux:table.column sortable :sorted="$sortBy === 'document_date'" :aria-sort="$sortBy === 'document_date' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('document_date')">
                    Date
                </flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'to_name'" :aria-sort="$sortBy === 'to_name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('to_name')">
                    Accountable Person
                </flux:table.column>
                <flux:table.column>Source</flux:table.column>
                <flux:table.column align="end">Lines</flux:table.column>
                <flux:table.column align="end">Total</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'status'" :aria-sort="$sortBy === 'status' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('status')">
                    Status
                </flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'renewal_due_on'" :aria-sort="$sortBy === 'renewal_due_on' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                    wire:click="sort('renewal_due_on')">
                    Renewal Due
                </flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->documents as $document)
                    @php $class = $document->ics_class; @endphp

                    <flux:table.row :key="$document->id">
                        <flux:table.cell>
                            @if (filled($document->document_number))
                                <flux:checkbox wire:model="selected" value="{{ $document->id }}"
                                    x-on:change="$dispatch('document-selection-changed')"
                                    aria-label="Select {{ $document->document_number }}" />
                            @endif
                        </flux:table.cell>

                        <flux:table.cell variant="strong" class="whitespace-nowrap font-mono font-medium">
                            @if (filled($document->document_number))
                                {{ $document->document_number }}
                            @else
                                <flux:text inline class="font-sans italic">Draft #{{ $document->id }}</flux:text>
                            @endif
                        </flux:table.cell>

                        @if ($isIcs)
                            <flux:table.cell>
                                @if ($class)
                                    <flux:badge size="sm" :color="$class->color()">{{ strtoupper($class->value) }}</flux:badge>
                                @endif
                            </flux:table.cell>
                        @endif

                        <flux:table.cell class="whitespace-nowrap">{{ $document->document_date?->format('M d, Y') }}</flux:table.cell>

                        <flux:table.cell>
                            {{ $document->to_name ?: '—' }}
                            @if (filled($document->to_position))
                                <flux:text size="sm" class="max-w-56 truncate" :title="$document->to_position">{{ $document->to_position }}</flux:text>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell>
                            @if ($document->requisition)
                                RIS {{ $document->requisition->ris_number ?: $document->requisition->request_number }}
                                @if (filled($document->requisition->office))
                                    <flux:text size="sm" class="max-w-48 truncate" :title="$document->requisition->office">{{ $document->requisition->office }}</flux:text>
                                @endif
                            @else
                                <flux:text inline size="sm">Hand-encoded</flux:text>
                            @endif
                            @if (filled($document->fund_cluster))
                                <flux:text size="sm" class="max-w-48 truncate" :title="$document->fund_cluster">{{ $document->fund_cluster }}</flux:text>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end">{{ number_format((int) $document->lines_count) }}</flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">₱{{ number_format((float) $document->lines_total, 2) }}</flux:table.cell>

                        <flux:table.cell>
                            @if ($document->status)
                                <flux:badge size="sm" :color="$document->status->color()">{{ $document->status->label() }}</flux:badge>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap">
                            @if ($document->renewal_due_on)
                                @php $dueSoon = $document->status === \App\Enums\PropertyDocumentStatus::Active && $document->renewal_due_on->lte($renewalSoon); @endphp
                                <flux:text inline :color="$dueSoon ? 'amber' : null" class="{{ $dueSoon ? 'font-medium' : '' }}">
                                    {{ $document->renewal_due_on->format('M d, Y') }}
                                </flux:text>
                            @else
                                <flux:text inline>—</flux:text>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end" class="whitespace-nowrap">
                            {{-- Fixed slots so print and open line up on every row, with or without a number --}}
                            <div class="ms-auto grid w-max grid-cols-[1.5rem_4.5rem] items-center gap-1">
                                @if (filled($document->document_number))
                                    <flux:tooltip content="Print {{ $document->document_number }}">
                                        <flux:button size="xs" variant="ghost" icon="printer" target="_blank"
                                            :href="route('property-management.documents.pdf', $document)"
                                            aria-label="Print {{ $document->document_number }}" />
                                    </flux:tooltip>
                                @else
                                    <span aria-hidden="true"></span>
                                @endif

                                <flux:button size="xs" variant="ghost" icon="pencil-square" class="w-full justify-start" aria-label="{{ ($document->isFinalized() ? 'Open ' : 'Edit ').($document->document_number ?: 'Draft #'.$document->id) }}"
                                    x-on:click="$flux.modal('property-document-editor').show(); $dispatch('edit-property-document', { id: {{ $document->id }} })">
                                    {{ $document->isFinalized() ? 'Open' : 'Edit' }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="{{ $columnCount }}">
                            <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                                <flux:icon name="document-text" variant="outline" class="size-8 text-zinc-400" />
                                <flux:heading size="sm">No {{ $numberLabel === 'ICS No.' ? 'custodian slips' : 'acknowledgment receipts' }} found</flux:heading>
                                <flux:text size="sm">
                                    Issue property items, then create the {{ $isIcs ? 'ICS' : 'PAR' }} from the Issuances page, or encode one by hand.
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    <livewire:property-management.property-document-editor />
</flux:card>

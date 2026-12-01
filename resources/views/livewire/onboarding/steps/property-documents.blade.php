{{-- Replica of livewire/property-management/partials/document-list.blade.php (the PAR page; the demo laptop is PPE) plus a read-only preview
     of the document editor's footer. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
@php $draft = collect($demo['rows'] ?? [])->first() ?? []; @endphp

<div class="space-y-6">
    <flux:card variant="default">
        <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
            <div>
                <flux:heading size="xl" level="2">Property Acknowledgment Receipts</flux:heading>
                <flux:text class="mt-1">Property, plant and equipment issued to an accountable person.</flux:text>
            </div>
            <div class="flex flex-wrap gap-2" data-tour="property-documents.new">
                <flux:button type="button" size="sm" icon="plus" variant="primary">New PAR</flux:button>
            </div>
        </div>

        <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
            <div class="md:flex-1">
                <flux:input aria-label="Search documents" icon="magnifying-glass" size="sm"
                    placeholder="Search PAR No., property no., serial, item, accountable person, office, RIS no., fund cluster" />
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <flux:select aria-label="Filter by status" size="sm" class="md:w-44">
                    <flux:select.option value="">All statuses</flux:select.option>
                    @foreach (\App\Enums\PropertyDocumentStatus::cases() as $option)
                        <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:switch label="Renewal Due Within 30 Days" align="left" />
            </div>
        </div>

        <flux:table data-tour="property-documents.table">
            <flux:table.columns>
                <flux:table.column sortable>PAR No.</flux:table.column>
                <flux:table.column sortable>Date</flux:table.column>
                <flux:table.column sortable>Accountable Person</flux:table.column>
                <flux:table.column>Source</flux:table.column>
                <flux:table.column align="end">Lines</flux:table.column>
                <flux:table.column align="end">Total</flux:table.column>
                <flux:table.column sortable>Status</flux:table.column>
                <flux:table.column sortable>Renewal Due</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['rows'] ?? [] as $row)
                    <flux:table.row :key="'demo-document-'.$loop->index">
                        <flux:table.cell variant="strong" class="whitespace-nowrap font-mono font-medium">
                            @if (! empty($row['number']))
                                {{ $row['number'] }}
                            @else
                                <flux:text inline class="font-sans italic">Draft #{{ $loop->iteration }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $row['document_date'] ?? '' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['accountable'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['source'] ?? '' }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $row['lines'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap tabular-nums">{{ $row['total'] ?? '' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'">{{ $row['status_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap"><flux:text inline>{{ $row['renewal_due'] ?? '—' }}</flux:text></flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap">
                            <div class="ms-auto grid w-max grid-cols-[1.5rem_4.5rem] items-center gap-1">
                                @if (! empty($row['number']))
                                    <flux:button type="button" size="xs" variant="ghost" icon="printer" aria-label="Print" />
                                @else
                                    <span aria-hidden="true"></span>
                                @endif
                                <flux:button type="button" size="xs" variant="ghost" icon="pencil-square" class="w-full justify-start"
                                    :data-tour="$loop->first ? 'property-documents.edit' : null">
                                    {{ ! empty($row['number']) ? 'Open' : 'Edit' }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Preview of the editor's header and footer, laid flat so the tour can point at Finalize --}}
    <flux:card class="space-y-6">
        <div>
            <flux:text size="sm">Editing draft</flux:text>
            <flux:heading size="lg">Property Acknowledgment Receipt</flux:heading>
        </div>

        <div class="grid gap-4 sm:grid-cols-2" data-tour="property-documents.numbers">
            <flux:input label="PAR No." class:input="font-mono" :value="$draft['number'] ?? ''" placeholder="Typed by you" readonly />
            <flux:input label="Accountable Person" :value="$draft['accountable'] ?? ''" readonly />
        </div>

        <div class="flex flex-wrap justify-end gap-2">
            <flux:button type="button" variant="ghost">Save draft</flux:button>
            <flux:button type="button" variant="primary" icon="lock-closed" data-tour="property-documents.finalize">Finalize</flux:button>
        </div>
    </flux:card>
</div>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'property-documents.table', 'title' => 'Drafts from issuance', 'description' => 'Releasing property creates ICS and PAR drafts for you. The class comes from the unit cost: low and high value semi-expendables go on an ICS, PPE like this laptop on a PAR.', 'side' => 'top'],
    ['anchor' => 'nav.property-documents-ics', 'title' => 'Custodian slips (ICS)', 'description' => 'Semi-expendable items, low or high value and below the PPE threshold, are drafted as an ICS from the same issuance. PPE goes to a PAR. ICS documents have their own page here.', 'side' => 'right'],
    ['anchor' => 'property-documents.numbers', 'title' => 'Fill in the numbers', 'description' => 'Type the control and property numbers. Quantity, unit and cost come from the issued unit and cannot be changed.', 'side' => 'top'],
    ['anchor' => 'property-documents.finalize', 'title' => 'Finalize to lock', 'description' => 'Finalizing checks every rule and locks the document. Later edits need a reason, and the property tags are queued.', 'side' => 'top', 'align' => 'end'],
    ['anchor' => 'property-documents.new', 'title' => 'Encode by hand', 'description' => 'You can also encode a PAR or ICS by hand for property issued before the system.', 'side' => 'left'],
]" />

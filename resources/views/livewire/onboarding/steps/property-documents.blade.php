{{-- Replica of livewire/property-management/partials/document-list.blade.php (the PAR page; the demo laptop is PPE) plus its document
     editor as a demo <flux:modal>. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
@php
    $draft = collect($demo['rows'] ?? [])->first() ?? [];
    $editor = $demo['editor'] ?? [];
    $line = $editor['line'] ?? [];
@endphp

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
                                    :data-tour="$loop->first ? 'property-documents.edit' : null"
                                    x-on:click="$flux.modal('demo-par-editor').show()">
                                    {{ ! empty($row['number']) ? 'Open' : 'Edit' }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

{{-- Replica of the document editor (livewire/property-management/property-document-editor.blade.php) for the draft PAR.
     Opened by Edit or by the tour. No <form>, no submit: fields are read-only and Save draft / Finalize are inert. --}}
<flux:modal name="demo-par-editor" class="w-[1200px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg">Draft PAR #1</flux:heading>
                <flux:badge size="sm" :color="$draft['status_color'] ?? 'zinc'">{{ $draft['status_label'] ?? '' }}</flux:badge>
            </div>
            <flux:text class="mt-1">Property Acknowledgment Receipt. Drafts can be changed freely until they're finalized.</flux:text>
        </div>

        <div class="field-row grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-tour="property-documents.numbers">
            <flux:input label="PAR No." class:input="font-mono" :value="$draft['number'] ?? ''" placeholder="2026-01-003" readonly aria-required="true" />
            <flux:input label="Fund Cluster" :value="$editor['fund_cluster'] ?? ''" placeholder="e.g. 05 - Internally Generated Funds" readonly aria-required="true" />
            <x-date-picker label="Date" disabled :placeholder="$editor['document_date'] ?? ($draft['document_date'] ?? null)" required />
            <flux:input label="IAR No." badge="Optional" readonly />
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <flux:fieldset class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                <div class="flex items-center gap-1">
                    <flux:legend>Issued by</flux:legend>
                    <x-field-hint label="Issued by">The person issuing the property.</x-field-hint>
                </div>
                <flux:description sr-only>The person issuing the property.</flux:description>
                <div class="mt-3 space-y-3">
                    <flux:input label="Name" :value="$editor['from_name'] ?? ''" readonly aria-required="true" />
                    <div class="field-row grid gap-3 sm:grid-cols-2">
                        <flux:input label="Position/Office" :value="$editor['from_position'] ?? ''" readonly aria-required="true" />
                        <x-date-picker label="Date" disabled />
                    </div>
                </div>
            </flux:fieldset>

            <flux:fieldset class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                <div class="flex items-center gap-1">
                    <flux:legend>Received by</flux:legend>
                    <x-field-hint label="Received by">The accountable person.</x-field-hint>
                </div>
                <flux:description sr-only>The accountable person.</flux:description>
                <div class="mt-3 space-y-3">
                    <flux:input label="Name" :value="$editor['to_name'] ?? ($draft['accountable'] ?? '')" readonly aria-required="true" />
                    <div class="field-row grid gap-3 sm:grid-cols-2">
                        <flux:input label="Position/Office" :value="$editor['to_position'] ?? ''" readonly aria-required="true" />
                        <x-date-picker label="Date" disabled />
                    </div>
                </div>
            </flux:fieldset>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading>Items</flux:heading>
                <flux:text>
                    Total
                    <span class="font-semibold tabular-nums text-zinc-800 dark:text-white">{{ $draft['total'] ?? '—' }}</span>
                </flux:text>
            </div>

            <div class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-white/10" data-tour="property-documents.line">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:text variant="strong" class="font-medium">Line 1</flux:text>
                    @if (! empty($line['class_label'] ?? $draft['class_label'] ?? null))
                        <flux:badge size="sm" :color="$line['class_color'] ?? ($draft['class_color'] ?? 'zinc')">{{ $line['class_label'] ?? $draft['class_label'] }}</flux:badge>
                    @endif
                    <flux:tooltip content="Quantity, unit and unit cost come from the issued unit and can't be changed here.">
                        <flux:badge size="sm" color="zinc" icon="truck">From issuance</flux:badge>
                    </flux:tooltip>

                    <div class="ms-auto">
                        <flux:text size="sm">
                            Line total
                            <span class="font-medium tabular-nums text-zinc-800 dark:text-white">{{ $line['line_total'] ?? ($draft['total'] ?? '—') }}</span>
                        </flux:text>
                    </div>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    <flux:input label="Item" class:input="font-semibold" :value="$line['item_name'] ?? ''" placeholder="e.g. ELECTRIC FAN" readonly aria-required="true" />
                    <flux:input label="Type / description" :value="$line['item_type'] ?? ''" placeholder="e.g. Industrial, Ground Type" readonly />
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <flux:input label="Brand" :value="$line['brand'] ?? ''" readonly />
                    <flux:input label="Model" :value="$line['model'] ?? ''" readonly />
                    <flux:input label="Serial No." class:input="font-mono" :value="$line['serial_number'] ?? ''" readonly />
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <flux:input label="Quantity" :value="$line['quantity'] ?? 1" readonly icon:trailing="lock-closed" />
                    <flux:input label="Unit" :value="$line['unit'] ?? 'unit'" readonly icon:trailing="lock-closed" />

                    <flux:field>
                        <flux:label>Unit cost</flux:label>
                        <flux:input.group>
                            <flux:input.group.prefix>₱</flux:input.group.prefix>
                            <flux:input :value="$line['unit_cost'] ?? ''" placeholder="0.00" readonly icon:trailing="lock-closed" />
                        </flux:input.group>
                    </flux:field>

                    <flux:input label="Property No." class:input="font-mono" :value="$line['property_number'] ?? ''"
                        placeholder="{{ now()->format('Y-m') }}-0001" readonly aria-required="true" />

                    <x-date-picker label="Date acquired" disabled :placeholder="$line['date_acquired'] ?? null" required />
                </div>
            </div>
        </div>

        <flux:separator variant="subtle" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <flux:button type="button" variant="ghost" icon="trash" class="text-red-500 hover:text-red-600">Delete draft</flux:button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="button" variant="filled">Save draft</flux:button>
                <flux:button type="button" variant="primary" icon="lock-closed" data-tour="property-documents.finalize">Finalize</flux:button>
            </div>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'property-documents.table', 'title' => 'Drafts from issuance', 'description' => 'Releasing property creates ICS and PAR drafts for you. The class comes from the unit cost: low and high value semi-expendables go on an ICS, PPE like this laptop on a PAR.', 'side' => 'top'],
    ['anchor' => 'nav.property-documents-ics', 'title' => 'Custodian slips (ICS)', 'description' => 'Semi-expendable items, low or high value and below the PPE threshold, are drafted as an ICS from the same issuance. PPE goes to a PAR. ICS documents have their own page here.', 'side' => 'right'],
    ['anchor' => 'property-documents.edit', 'title' => 'Open the draft', 'description' => 'Open a draft to complete it before it is finalized. Drafts with no number yet show Edit instead.', 'side' => 'left'],
    ['anchor' => 'property-documents.numbers', 'title' => 'Fill in the numbers', 'description' => 'Type the PAR number and fund cluster. Numbers stay blank until you type them; nothing is generated for you.', 'side' => 'bottom', 'modal' => 'demo-par-editor'],
    ['anchor' => 'property-documents.line', 'title' => 'Locked from issuance', 'description' => 'Add the property number for each line. Quantity, unit and cost come from the issued unit and cannot be changed.', 'side' => 'top', 'modal' => 'demo-par-editor'],
    ['anchor' => 'property-documents.finalize', 'title' => 'Finalize to lock', 'description' => 'Finalizing checks every rule and locks the document. Later edits need a reason, and the property tags are queued.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-par-editor'],
    ['anchor' => 'property-documents.new', 'title' => 'Encode by hand', 'description' => 'You can also encode a PAR or ICS by hand for property issued before the system.', 'side' => 'left'],
]" />

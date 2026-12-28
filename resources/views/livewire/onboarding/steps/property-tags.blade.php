{{-- Replica of livewire/property-management/property-tag-queue.blade.php (queue and print panel) plus
     the "Did these tags print correctly?" confirmation as a demo <flux:modal>. Fed by $demo. Read-only: no wire: actions, nothing prints. --}}
@php
    $rows = $demo['rows'] ?? [];
    $count = count($rows);
    $columns = 2;
    $perSheet = 10;
@endphp

<flux:card variant="default">
    <div class="mb-4">
        <flux:heading size="xl" level="2">Property Tags</flux:heading>
        <flux:text class="mt-1">
            Tags from finalized ICS and PAR documents. Select tags, pick the sticker sheet and the first free slot, then print and confirm which came out right.
        </flux:text>
    </div>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
        {{-- Queue --}}
        <div class="min-w-0 space-y-4">
            <div class="space-y-2">
                <div class="flex flex-col gap-2 md:flex-row md:items-center">
                    <div class="md:flex-1">
                        <flux:input aria-label="Search tags" icon="magnifying-glass" size="sm"
                            placeholder="Search property no., item, serial, accountable person, document no." />
                    </div>
                    <flux:select size="sm" class="md:w-36" aria-label="Status">
                        <flux:select.option value="">All statuses</flux:select.option>
                        @foreach (\App\Enums\PropertyTagStatus::cases() as $option)
                            <flux:select.option value="{{ $option->value }}" :selected="$option === \App\Enums\PropertyTagStatus::Pending">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select size="sm" class="md:w-32" aria-label="Document type">
                        <flux:select.option value="">ICS & PAR</flux:select.option>
                        <flux:select.option value="ics">ICS</flux:select.option>
                        <flux:select.option value="par">PAR</flux:select.option>
                    </flux:select>
                </div>
                <div class="flex flex-col gap-2 md:flex-row md:items-center">
                    <flux:input size="sm" class="md:w-48" placeholder="Fund cluster" aria-label="Fund cluster" />
                    <flux:input size="sm" class="md:w-48" placeholder="Office" aria-label="Office" />
                    <x-date-picker size="sm" aria-label="Document date from" placeholder="From" class="md:w-40" disabled />
                    <x-date-picker size="sm" aria-label="Document date to" placeholder="To" align="end" class="md:w-40" disabled />
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <flux:text size="sm">
                    <span class="font-medium text-zinc-800 dark:text-white">{{ number_format($count) }}</span> selected
                </flux:text>
                <flux:button type="button" size="xs" variant="ghost">Select page</flux:button>
                <flux:button type="button" size="xs" variant="ghost">Select all matching</flux:button>
            </div>

            <flux:table data-tour="property-tags.table">
                <flux:table.columns>
                    <flux:table.column class="w-8"><span class="sr-only">Select</span></flux:table.column>
                    <flux:table.column sortable>Property No.</flux:table.column>
                    <flux:table.column sortable>Item</flux:table.column>
                    <flux:table.column sortable>Accountable Person</flux:table.column>
                    <flux:table.column>Document</flux:table.column>
                    <flux:table.column sortable>Status</flux:table.column>
                    <flux:table.column align="end">Prints</flux:table.column>
                    <flux:table.column sortable>Last Printed</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($rows as $row)
                        <flux:table.row :key="'demo-tag-'.$loop->index">
                            <flux:table.cell>
                                <flux:checkbox checked aria-label="Select tag" />
                            </flux:table.cell>
                            <flux:table.cell variant="strong" class="whitespace-nowrap font-mono text-xs">{{ $row['property_number'] ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="max-w-64">
                                <flux:text variant="strong" class="truncate font-medium">{{ $row['item'] ?? '—' }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell>{{ $row['accountable'] ?? '—' }}</flux:table.cell>
                            {{-- The real column shows PropertyDocuments::label(): the type prefix plus the number. --}}
                            <flux:table.cell class="whitespace-nowrap">{{ ! empty($row['document']) ? 'PAR '.$row['document'] : '—' }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'"
                                    :data-tour="$loop->first ? 'property-tags.status' : null">{{ $row['status_label'] ?? '' }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ $row['prints'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">{{ $row['last_printed'] ?? '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>

        {{-- Print panel --}}
        <div class="space-y-5 xl:sticky xl:top-4 xl:self-start">
            <flux:card size="sm" class="space-y-5">
                <flux:heading>Print</flux:heading>

                <flux:field data-tour="property-tags.sheet">
                    <flux:label>Sticker Sheet</flux:label>
                    <flux:select aria-label="Sticker sheet">
                        <flux:select.option value="default">A4 · 2 × 5</flux:select.option>
                    </flux:select>
                </flux:field>

                <flux:field data-tour="property-tags.slot">
                    <flux:label>Start at Slot 1</flux:label>
                    <flux:description>Click the first unused sticker on the sheet.</flux:description>
                    <div class="mt-2 grid gap-1 rounded-lg border border-zinc-200 bg-zinc-50 p-2 dark:border-white/10 dark:bg-white/5"
                        style="grid-template-columns: repeat({{ $columns }}, minmax(0, 1fr));" role="radiogroup" aria-label="Start slot">
                        @for ($slot = 1; $slot <= $perSheet; $slot++)
                            <flux:button type="button" size="xs" :variant="$slot === 1 ? 'primary' : 'filled'"
                                class="w-full tabular-nums" role="radio" :aria-checked="$slot === 1 ? 'true' : 'false'">
                                {{ $slot }}
                            </flux:button>
                        @endfor
                    </div>
                </flux:field>

                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-zinc-50 p-2 dark:bg-white/5">
                        <div class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">{{ number_format($count) }}</div>
                        <flux:text size="sm">tags</flux:text>
                    </div>
                    <div class="rounded-lg bg-zinc-50 p-2 dark:bg-white/5">
                        <div class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">0</div>
                        <flux:text size="sm">printed before</flux:text>
                    </div>
                    <div class="rounded-lg bg-zinc-50 p-2 dark:bg-white/5">
                        <div class="text-lg font-semibold tabular-nums text-zinc-800 dark:text-white">1</div>
                        <flux:text size="sm">sheet</flux:text>
                    </div>
                </div>

                <flux:button type="button" variant="primary" icon="printer" class="w-full" data-tour="property-tags.preview"
                    x-on:click="$flux.modal('demo-confirm-printed').show()">
                    Preview &amp; print
                </flux:button>

                <flux:separator variant="subtle" />

                <flux:button type="button" variant="ghost" icon="viewfinder-circle" class="w-full">Calibration page</flux:button>
            </flux:card>
        </div>
    </div>
</flux:card>
{{-- Replica of the print confirmation (livewire/property-management/property-tag-queue.blade.php, "confirm-tags-printed").
     Opened by Preview & print or by the tour; nothing prints. Checkboxes are disabled and both buttons only close it. --}}
<flux:modal name="demo-confirm-printed" class="w-[560px] max-w-[95vw]" :dismissible="false" :closable="false">
    <div class="space-y-5">
        <div class="pr-8">
            <flux:heading size="lg">Did these tags print correctly?</flux:heading>
            <flux:text class="mt-1">
                Untick any that came out wrong. Ticked tags are marked Printed; unticked tags stay Pending so you can print them again.
            </flux:text>
        </div>

        <div class="max-h-80 overflow-y-auto rounded-lg border border-zinc-800/10 p-3 dark:border-white/10" data-tour="property-tags.confirm">
            <flux:checkbox.group aria-label="Tags that printed correctly">
                @foreach ($rows as $row)
                    <flux:checkbox checked disabled :value="'demo-'.$loop->index"
                        :label="($row['property_number'] ?? null) ?: '—'"
                        :description="$row['item'] ?? ''" />
                @endforeach
            </flux:checkbox.group>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text size="sm">{{ $count }} of {{ $count }} ticked</flux:text>

            <div class="flex gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Not now</flux:button>
                </flux:modal.close>
                <flux:modal.close>
                    <flux:button type="button" variant="primary" icon="check">Confirm printed</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'property-tags.table', 'title' => 'Tags waiting to print', 'description' => 'Finalizing a PAR, and an ICS when your settings say so, adds one Pending tag per line here.', 'side' => 'top'],
    ['anchor' => 'property-tags.sheet', 'title' => 'Pick the sticker sheet', 'description' => 'Choose the sheet layout loaded in the printer. An A4 2 by 5 sheet is always available.', 'side' => 'left'],
    ['anchor' => 'property-tags.slot', 'title' => 'Reuse a half-used sheet', 'description' => 'Click the first free sticker so a partly used sheet is not wasted.', 'side' => 'left'],
    ['anchor' => 'property-tags.preview', 'title' => 'Preview and print', 'description' => 'This opens a PDF preview. Previewing changes nothing until you confirm.', 'side' => 'left'],
    ['anchor' => 'property-tags.confirm', 'title' => 'Confirm what printed', 'description' => 'Tick the tags that came out right. Each print is logged, and reprints need a reason.', 'side' => 'right', 'modal' => 'demo-confirm-printed'],
]" />

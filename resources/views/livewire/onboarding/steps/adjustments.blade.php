{{-- Replica of livewire/inventory/adjustments.blade.php, fed by $demo. Read-only: no wire: actions. --}}
<flux:card variant="default">
    <div class="mb-4">
        <flux:heading size="xl" level="2">Adjustments</flux:heading>
        <flux:text class="mt-1">
            Permanent record of damage, losses, expiry write-offs, count corrections and returns.
        </flux:text>
    </div>

    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search adjustments" icon="magnifying-glass" size="sm"
                placeholder="Search item, batch, lot, reason, names" />
        </div>

        <div class="flex items-center gap-2">
            <flux:select aria-label="Filter by adjustment type" size="sm" class="md:w-48" data-tour="adjustments.type-filter">
                <flux:select.option value="">All types</flux:select.option>
                @foreach (\App\Enums\AdjustmentType::cases() as $option)
                    <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="button" size="sm" icon="plus" data-tour="adjustments.add">New Adjustment</flux:button>
        </div>
    </div>

    <div x-data="{ open: 0, toggle(id) { this.open = this.open === id ? null : id } }">
        <flux:table data-tour="adjustments.table">
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">Details</span></flux:table.column>
                <flux:table.column sortable>Date</flux:table.column>
                <flux:table.column sortable>Type</flux:table.column>
                <flux:table.column sortable>Item / Batch</flux:table.column>
                <flux:table.column align="end">Previous</flux:table.column>
                <flux:table.column align="end">Change</flux:table.column>
                <flux:table.column align="end">New</flux:table.column>
                <flux:table.column>Reason</flux:table.column>
                <flux:table.column sortable>Requested By</flux:table.column>
                <flux:table.column sortable>Approved By</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['rows'] ?? [] as $row)
                    @php $change = (string) ($row['change'] ?? '0'); @endphp
                    <flux:table.row :key="'demo-adjustment-'.$loop->index">
                        <flux:table.cell>
                            <flux:button type="button" size="xs" variant="ghost" square x-on:click="toggle({{ $loop->index }})"
                                x-bind:aria-expanded="open === {{ $loop->index }}" aria-label="Show details for this adjustment">
                                <flux:icon.chevron-right variant="micro" class="transition-transform"
                                    x-bind:class="open === {{ $loop->index }} && 'rotate-90'" />
                            </flux:button>
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            {{ $row['date'] ?? '' }}
                            @if (! empty($row['time']))
                                <flux:text size="sm">{{ $row['time'] }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['type_color'] ?? 'zinc'"
                                :data-tour="$loop->first ? 'adjustments.type' : null">
                                {{ $row['type_label'] ?? '' }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:text variant="strong" class="font-medium">{{ $row['item'] ?? '—' }}</flux:text>
                            <flux:text size="sm">{{ $row['batch_number'] ?? '—' }} · {{ $row['lot_number'] ?? '—' }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell align="end" :data-tour="$loop->first ? 'adjustments.previous' : null">{{ $row['previous'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:text inline :color="str_starts_with($change, '-') ? 'red' : 'green'" class="font-medium">
                                {{ $change }}
                            </flux:text>
                        </flux:table.cell>
                        <flux:table.cell align="end" variant="strong" :data-tour="$loop->first ? 'adjustments.new' : null">{{ $row['new'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell class="max-w-64">
                            <flux:text class="truncate">{{ $row['reason'] ?? '' }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell>{{ $row['requested_by'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['approved_by'] ?? '—' }}</flux:table.cell>
                    </flux:table.row>

                    <flux:table.row :key="'demo-adjustment-'.$loop->index.'-details'" x-cloak x-show="open === {{ $loop->index }}">
                        <flux:table.cell colspan="10" class="whitespace-normal">
                            <div class="grid gap-6 rounded-lg bg-zinc-50 p-4 md:grid-cols-3 dark:bg-white/5"
                                @if ($loop->first) data-tour="adjustments.details" @endif>
                                <div class="space-y-2 md:col-span-2">
                                    <flux:text size="sm">Reason</flux:text>
                                    <flux:text variant="strong" class="whitespace-pre-line break-words">{{ $row['reason'] ?? '' }}</flux:text>
                                    <flux:text size="sm" class="pt-2">
                                        Adjustments are permanent. To fix a mistake, record a new adjustment.
                                    </flux:text>
                                </div>
                                <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                                    @foreach ([
                                        'Batch No.' => $row['batch_number'] ?? null,
                                        'Lot No.' => $row['lot_number'] ?? null,
                                        'Requested By' => $row['requested_by'] ?? null,
                                        'Approved By' => $row['approved_by'] ?? null,
                                    ] as $label => $value)
                                        <div class="min-w-0">
                                            <flux:text size="sm">{{ $label }}</flux:text>
                                            <flux:text variant="strong" class="break-words">{{ $value ?? '—' }}</flux:text>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</flux:card>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'adjustments.add', 'title' => 'Record an adjustment', 'description' => 'Use this when stock changes outside a request: damage, loss, an expiry write-off, a recount or a return. Each one changes a single batch.', 'side' => 'left'],
    ['anchor' => 'adjustments.type', 'title' => 'Adjustment type', 'description' => 'The type explains why stock changed. Here, a damaged box was written off.'],
    ['anchor' => 'adjustments.previous', 'through' => 'adjustments.new', 'title' => 'Before and after', 'description' => 'Previous, change and new quantities are kept for every adjustment, and each one writes a ledger entry.', 'side' => 'left'],
    ['anchor' => 'adjustments.details', 'title' => 'Append-only', 'description' => 'Adjustments can never be edited or deleted. To fix a mistake, record a new adjustment.', 'side' => 'top'],
]" />

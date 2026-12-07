{{-- Replica of livewire/monitoring/expiration-monitoring.blade.php plus its write-off modal as a demo <flux:modal>.
     Fed by $demo. Read-only: no Livewire actions, nothing submits. --}}
@php
    use App\Livewire\Monitoring\ExpirationMonitoring;

    $summary = $demo['summary'] ?? [];
    $timeline = $demo['timeline'] ?? [];
    $hasTimeline = collect($timeline)->contains(fn ($r) => ($r['expired'] ?? 0) > 0 || ($r['expiring'] ?? 0) > 0);

    $tiles = [
        'expired' => ['label' => 'Expired', 'icon' => 'exclamation-triangle', 'tone' => 'red'],
        '7' => ['label' => 'Within 7 days', 'icon' => 'fire', 'tone' => 'orange'],
        '30' => ['label' => 'Within 30 days', 'icon' => 'clock', 'tone' => 'amber'],
        '90' => ['label' => 'Within 90 days', 'icon' => 'calendar-days', 'tone' => 'sky'],
    ];

    $toneClasses = [
        'red' => 'text-red-600 dark:text-red-400',
        'orange' => 'text-orange-600 dark:text-orange-400',
        'amber' => 'text-amber-600 dark:text-amber-400',
        'sky' => 'text-sky-600 dark:text-sky-400',
    ];
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <flux:card variant="default">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <flux:heading size="xl" level="2">Expiration Monitoring</flux:heading>
                <flux:text class="mt-1">Track batches nearing their expiration date and write off expired stock.</flux:text>
            </div>

            <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down">Export</flux:button>
        </div>
    </flux:card>

    {{-- Summary tiles --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-tour="expiration-monitoring.tiles">
        @foreach ($tiles as $key => $tile)
            @php
                $data = $summary[$key] ?? [];
                $batches = (int) ($data['batches'] ?? 0);
                $text = $toneClasses[$tile['tone']];
            @endphp
            <button type="button" class="rounded-xl text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                <flux:card size="sm" class="flex h-full flex-col gap-2 hover:bg-zinc-50 dark:hover:bg-white/5">
                    <div class="flex items-center justify-between gap-2">
                        <flux:text size="sm">{{ $tile['label'] }}</flux:text>
                        <flux:icon :name="$tile['icon']" variant="micro" @class([$text => $batches > 0, 'text-zinc-400' => $batches === 0]) />
                    </div>

                    <div class="flex items-baseline gap-2">
                        <flux:heading size="xl" @class(['tabular-nums', "$text!" => $batches > 0])>
                            {{ number_format($batches) }}
                        </flux:heading>
                        <flux:text size="sm">{{ Str::plural('batch', $batches) }}</flux:text>
                    </div>

                    <flux:text size="sm" class="text-zinc-500 dark:text-zinc-400">
                        {{ number_format((int) ($data['units'] ?? 0)) }} units · {{ $data['value'] ?? '0.00' }} value
                    </flux:text>
                </flux:card>
            </button>
        @endforeach
    </div>

    {{-- Value at risk by month --}}
    <flux:card data-tour="expiration-monitoring.chart">
        <flux:heading>Value at risk</flux:heading>
        <flux:text size="sm" class="mb-4">Value of stock already expired, and expiring in each of the next six months</flux:text>

        @if ($hasTimeline)
            <x-chart :value="$timeline" stacked class="h-56">
                <x-chart.bar field="expired" label="Expired" class="text-red-500 dark:text-red-400" />
                <x-chart.bar field="expiring" label="Expiring" class="text-amber-500 dark:text-amber-400" />
                <x-chart.axis axis="x" field="month" />
                <x-chart.axis axis="y" :format="['notation' => 'compact']" />
                <x-chart.cursor />
                <x-chart.tooltip :value-format="['minimumFractionDigits' => 2, 'maximumFractionDigits' => 2]" />
            </x-chart>
        @else
            <x-reports.empty icon="check-circle" message="Nothing expired or expiring in the next six months." class="h-40" />
        @endif
    </flux:card>

    {{-- Batch list --}}
    <flux:card>
        <div class="mb-4" data-tour="expiration-monitoring.batches">
            <flux:heading>Tracked batches</flux:heading>
            <flux:text size="sm">Batches with an expiration date and stock left. Tick expired batches to write several off at once.</flux:text>
        </div>

        {{-- Toolbar --}}
        <div class="mb-4 flex flex-col gap-2 lg:flex-row lg:items-center">
            <div class="lg:flex-1">
                <flux:input aria-label="Search batches" icon="magnifying-glass" size="sm" placeholder="Search item, code, batch or lot" />
            </div>

            <div class="flex flex-wrap items-center gap-2" data-tour="expiration-monitoring.filters">
                <flux:select size="sm" class="w-full sm:w-52" aria-label="Status">
                    @foreach (ExpirationMonitoring::STATUSES as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select size="sm" class="w-full sm:w-52" aria-label="Location">
                    <flux:select.option value="">All locations</flux:select.option>
                    @foreach ($demo['locations'] ?? [] as $location)
                        <flux:select.option value="{{ $loop->index }}">{{ $location }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select size="sm" class="w-full sm:w-44" aria-label="Sort">
                    @foreach (ExpirationMonitoring::SORTS as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        @php $firstExpired = collect($demo['batches'] ?? [])->search(fn ($b) => ! empty($b['expired'])); @endphp

        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">Select</span></flux:table.column>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column>Batch / Lot</flux:table.column>
                <flux:table.column>Location</flux:table.column>
                <flux:table.column align="end">Remaining</flux:table.column>
                <flux:table.column align="end">Value</flux:table.column>
                <flux:table.column>Expires</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['batches'] ?? [] as $batch)
                    @php $expired = ! empty($batch['expired']); @endphp
                    <flux:table.row :key="'demo-exp-'.$loop->index" :data-tour="$loop->index === $firstExpired ? 'expiration-monitoring.write-off' : null">
                        <flux:table.cell>
                            @if ($expired)
                                <flux:checkbox aria-label="Select batch {{ $batch['batch_number'] ?? '' }}" />
                            @endif
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $batch['item'] ?? 'Unknown item' }}</div>
                            <flux:text size="sm">{{ $batch['item_code'] ?? '' }}</flux:text>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div>{{ $batch['batch_number'] ?? '—' }}</div>
                            <flux:text size="sm">{{ $batch['lot_number'] ?? '—' }}</flux:text>
                        </flux:table.cell>

                        <flux:table.cell>{{ $batch['location'] ?? '—' }}</flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums">
                            {{ number_format((int) ($batch['remaining'] ?? 0)) }}
                            <span class="text-zinc-400">{{ $batch['unit'] ?? '' }}</span>
                        </flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums">{{ $batch['value'] ?? '0.00' }}</flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap">{{ $batch['expires'] ?? '' }}</flux:table.cell>

                        <flux:table.cell :data-tour="$loop->first ? 'expiration-monitoring.status' : null">
                            <flux:badge size="sm" :color="$batch['badge_color'] ?? 'zinc'">{{ $batch['badge_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            @if ($expired)
                                <flux:button size="xs" variant="ghost" icon="trash" tooltip="Write off"
                                    aria-label="Write off batch {{ $batch['batch_number'] ?? '' }}"
                                    x-on:click="$flux.modal('demo-write-off').show()" />
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

{{-- Replica of the write-off confirmation (livewire/monitoring/expiration-monitoring.blade.php, "expiry-write-off").
     Opened by the trash button or by the tour. No form element, no submit button: fields are read-only and Write off is inert. --}}
@php
    $writeOff = $demo['write_off'] ?? [];
    $writeOffBatches = collect($demo['batches'] ?? [])->filter(fn ($b) => ! empty($b['expired']))->values();
    $writeOffCount = (int) ($writeOff['batches'] ?? $writeOffBatches->count());
@endphp
<flux:modal name="demo-write-off" class="w-[640px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">Write off expired stock</flux:heading>
            <flux:text class="mt-1">
                Each batch is set to zero with a permanent Expiry Write-off adjustment. This can't be undone.
            </flux:text>
        </div>

        <div class="max-h-56 divide-y divide-zinc-100 overflow-y-auto rounded-lg border border-zinc-200 dark:divide-white/10 dark:border-white/10"
            data-tour="expiration-monitoring.write-off-batches">
            @foreach ($writeOffBatches as $batch)
                <div class="flex items-center justify-between gap-4 px-3 py-2" wire:key="demo-wo-{{ $loop->index }}">
                    <div class="min-w-0">
                        <div class="truncate text-sm font-medium text-zinc-800 dark:text-white">{{ $batch['item'] ?? '' }}</div>
                        <flux:text size="sm">
                            {{ $batch['batch_number'] ?? '—' }} · expired {{ $batch['expires'] ?? '' }}
                        </flux:text>
                    </div>
                    <div class="shrink-0 text-right text-sm tabular-nums">
                        <div class="font-medium text-red-600 dark:text-red-400">−{{ number_format((int) ($batch['remaining'] ?? 0)) }} {{ $batch['unit'] ?? '' }}</div>
                        <flux:text size="sm">{{ $batch['value'] ?? '0.00' }}</flux:text>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex items-center justify-between text-sm">
            <flux:text>{{ $writeOffCount }} {{ Str::plural('batch', $writeOffCount) }}</flux:text>
            <flux:text variant="strong" class="tabular-nums">
                {{ number_format((int) ($writeOff['units'] ?? 0)) }} units ·
                {{ $writeOff['value'] ?? '0.00' }} value
            </flux:text>
        </div>

        <div class="space-y-6" data-tour="expiration-monitoring.write-off-reason">
            <flux:textarea label="Reason" rows="2" readonly>{{ $writeOff['reason'] ?? '' }}</flux:textarea>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input label="Requested By" :value="$writeOff['requested_by'] ?? ''" readonly />
                <flux:input label="Approved By" placeholder="Name of approver" :value="$writeOff['approved_by'] ?? ''" readonly />
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost" type="button">Cancel</flux:button>
            </flux:modal.close>

            <flux:button type="button" variant="danger" data-tour="expiration-monitoring.write-off-confirm">
                Write off
            </flux:button>
        </div>
    </div>
</flux:modal>

@php $writeOffAnchor = $firstExpired === false ? 'expiration-monitoring.batches' : 'expiration-monitoring.write-off'; @endphp

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'expiration-monitoring.tiles', 'title' => 'Expiry windows', 'description' => 'Batches already expired, and those expiring within 7, 30 and 90 days, with their units and value. Click a tile to filter the list.', 'side' => 'bottom'],
    ['anchor' => 'expiration-monitoring.chart', 'title' => 'Value at risk', 'description' => 'How much stock value has already expired, and how much expires in each of the next six months, so you can use it up in time.', 'side' => 'top'],
    ['anchor' => 'expiration-monitoring.status', 'title' => 'Days left', 'description' => 'Each batch shows how many days it has left, or how long ago it expired. Red is expired or due today, orange is within a week.'],
    ['anchor' => $writeOffAnchor, 'title' => 'Write off expired stock', 'description' => 'Expired batches are never issued. An expired batch gets a tick box and a write-off button on its row: write off one, or tick several and write them off at once.', 'side' => 'top'],
    ...($firstExpired === false ? [] : [
        ['anchor' => 'expiration-monitoring.write-off-batches', 'title' => 'Check what goes', 'description' => 'The write-off lists every batch you picked, with the units and value that leave stock.', 'side' => 'bottom', 'modal' => 'demo-write-off'],
        ['anchor' => 'expiration-monitoring.write-off-reason', 'title' => 'Reason and sign-off', 'description' => 'The reason comes filled in from your disposal policy. Add who requested and who approved the write-off.', 'side' => 'top', 'modal' => 'demo-write-off'],
        ['anchor' => 'expiration-monitoring.write-off-confirm', 'title' => 'Permanent by design', 'description' => 'Adjustments can never be edited or deleted. Writing off sets each batch to zero and records it in the ledger.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-write-off'],
    ]),
    ['anchor' => 'expiration-monitoring.filters', 'title' => 'Filter and sort', 'description' => 'Narrow by expiry window or storage location, and sort by soonest expiry, value or units.'],
]" />

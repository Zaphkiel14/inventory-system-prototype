{{-- Replica of livewire/monitoring/stock-reconciliation.blade.php, fed by $demo. Read-only: no Livewire actions,
     and the per-item exceptions flyout is left out because it only opens from an action. --}}
@php
    use App\Livewire\Monitoring\StockReconciliation as Page;

    $rows = $demo['rows'] ?? [];
    $exceptions = $demo['exceptions'] ?? [];
    $totals = array_merge(['items' => 0, 'balanced' => 0, 'short' => 0, 'overflow' => 0, 'unverified' => 0], $demo['totals'] ?? []);
    $period = $demo['period'] ?? [];

    $kinds = array_map(fn ($k) => $k[0], Page::EXCEPTION_KINDS);
    $signed = fn ($n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')).number_format(abs((int) $n));
    $allGood = $totals['items'] > 0 && $totals['short'] === 0 && $totals['overflow'] === 0 && $totals['unverified'] === 0 && $exceptions === [];
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <flux:card variant="default">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <flux:heading size="xl" level="2">Stock Reconciliation</flux:heading>
                <flux:text class="mt-1">
                    Checks that opening + received − issued ± adjusted equals the stock actually on hand, and flags ledger entries that do not add up.
                </flux:text>
            </div>

            <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down" data-tour="stock-reconciliation.export">
                Export
            </flux:button>
        </div>
    </flux:card>

    {{-- KPIs --}}
    <div @class(['grid grid-cols-1 gap-4 sm:grid-cols-2', 'xl:grid-cols-5' => $totals['unverified'] === 0, 'xl:grid-cols-6' => $totals['unverified'] > 0])
        data-tour="stock-reconciliation.kpis">
        @foreach ([
            ['Items checked', $totals['items'], 'clipboard-document-check', null],
            ['Balanced', $totals['balanced'], 'check-circle', 'text-emerald-700! dark:text-emerald-400!'],
            ['Short', $totals['short'], 'arrow-trending-down', 'text-red-600! dark:text-red-400!'],
            ['Overflow', $totals['overflow'], 'arrow-trending-up', 'text-amber-700! dark:text-amber-400!'],
            ...($totals['unverified'] > 0 ? [['Unverified', $totals['unverified'], 'question-mark-circle', 'text-zinc-500! dark:text-zinc-400!']] : []),
            ['Exceptions', count($exceptions), 'exclamation-triangle', $exceptions !== [] ? 'text-red-600! dark:text-red-400!' : null],
        ] as [$label, $value, $icon, $tone])
            <flux:card size="sm" class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-2">
                    <flux:text size="sm">{{ $label }}</flux:text>
                    <flux:icon :name="$icon" variant="micro" class="text-zinc-400" />
                </div>
                <flux:heading size="xl" @class(['tabular-nums', $tone])>{{ number_format((int) $value) }}</flux:heading>
            </flux:card>
        @endforeach
    </div>

    @if ($allGood)
        <flux:callout variant="success" icon="check-circle" heading="All stock accounted for in this period." data-tour="stock-reconciliation.all-good" />
    @endif

    {{-- Filters --}}
    <flux:card>
        <div class="space-y-3">
            <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
                <div class="lg:flex-1">
                    <flux:input aria-label="Search items" icon="magnifying-glass" size="sm" placeholder="Search item" />
                </div>

                <div class="flex flex-wrap items-center gap-2" data-tour="stock-reconciliation.filters">
                    <flux:select size="sm" class="w-full sm:w-40" aria-label="Period">
                        @foreach (Page::RANGES as $key => $label)
                            <flux:select.option value="{{ $key }}" :selected="$key === '30'">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select size="sm" class="w-full sm:w-40" aria-label="Category">
                        <flux:select.option value="">All categories</flux:select.option>
                        @foreach ($demo['categories'] ?? [] as $name)
                            <flux:select.option value="{{ $loop->index }}">{{ $name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select size="sm" class="w-full sm:w-40" aria-label="Location">
                        <flux:select.option value="">All locations</flux:select.option>
                        @foreach ($demo['locations'] ?? [] as $name)
                            <flux:select.option value="{{ $loop->index }}">{{ $name }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select size="sm" class="w-full sm:w-40" aria-label="Status">
                        @foreach (Page::STATUSES as $key => $label)
                            <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>

            <flux:text size="sm">
                Showing <span class="font-medium text-zinc-800 dark:text-white">{{ $period['from'] ?? '' }}</span>
                – <span class="font-medium text-zinc-800 dark:text-white">{{ $period['to'] ?? '' }}</span>.
            </flux:text>
        </div>
    </flux:card>

    {{-- Items --}}
    <flux:card>
        <flux:table data-tour="stock-reconciliation.table">
            <flux:table.columns>
                <flux:table.column sortable>Item</flux:table.column>
                <flux:table.column align="end">Opening</flux:table.column>
                <flux:table.column align="end">Received (+)</flux:table.column>
                <flux:table.column align="end">Issued (−)</flux:table.column>
                <flux:table.column align="end">Adjusted (±)</flux:table.column>
                <flux:table.column align="end">Expected</flux:table.column>
                <flux:table.column align="end">Actual</flux:table.column>
                <flux:table.column align="end" sortable>Variance</flux:table.column>
                <flux:table.column sortable>Status</flux:table.column>
                <flux:table.column>Exceptions</flux:table.column>
                <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($rows as $row)
                    @php
                        $actual = $row['actual'] ?? null;
                        $variance = $row['variance'] ?? null;
                        $status = $row['status'] ?? 'balanced';
                        $rowKinds = $row['exception_kinds'] ?? [];
                        $shown = array_slice($rowKinds, 0, 2, true);
                        $hidden = array_slice($rowKinds, 2, null, true);
                    @endphp
                    <flux:table.row :key="'demo-rec-'.$loop->index">
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $row['name'] ?? '' }}</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['unit'] ?? '' }}</div>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ number_format((int) ($row['opening'] ?? 0)) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ number_format((int) ($row['received'] ?? 0)) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ number_format((int) ($row['issued'] ?? 0)) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $signed($row['adjusted'] ?? 0) }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums font-medium" :data-tour="$loop->first ? 'stock-reconciliation.expected' : null">
                            {{ number_format((int) ($row['expected'] ?? 0)) }}
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums font-medium">
                            {{ $actual === null ? '—' : number_format((int) $actual) }}
                        </flux:table.cell>
                        <flux:table.cell align="end" @class([
                            'tabular-nums font-medium',
                            'text-red-600 dark:text-red-400' => $variance !== null && $variance < 0,
                            'text-amber-700 dark:text-amber-400' => $variance !== null && $variance > 0,
                        ]) :data-tour="$loop->first ? 'stock-reconciliation.variance' : null">
                            {{ $variance === null ? '—' : $signed($variance) }}
                        </flux:table.cell>
                        <flux:table.cell :data-tour="$loop->first ? 'stock-reconciliation.status' : null">
                            @if ($status === 'unverified')
                                <flux:tooltip content="No per-location balance history for past dates">
                                    <div class="inline-flex"><flux:badge size="sm" color="zinc">Unverified</flux:badge></div>
                                </flux:tooltip>
                            @else
                                <flux:badge size="sm" :color="$row['status_color'] ?? match ($status) { 'balanced' => 'green', 'short' => 'red', default => 'amber' }">
                                    {{ $row['status_label'] ?? ucfirst($status) }}
                                </flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($rowKinds !== [])
                                <div class="flex flex-wrap items-center gap-1">
                                    @foreach ($shown as $kind => $count)
                                        <flux:tooltip :content="Page::EXCEPTION_KINDS[$kind][2] ?? $kind">
                                            <div class="inline-flex">
                                                <flux:badge size="sm" color="red">{{ Page::EXCEPTION_KINDS[$kind][1] ?? $kind }} ×{{ $count }}</flux:badge>
                                            </div>
                                        </flux:tooltip>
                                    @endforeach
                                    @if ($hidden)
                                        <flux:tooltip :content="collect($hidden)->map(fn ($c, $k) => (Page::EXCEPTION_KINDS[$k][1] ?? $k).' ×'.$c)->join(', ')">
                                            <div class="inline-flex">
                                                <flux:badge size="sm" color="zinc">+{{ count($hidden) }}</flux:badge>
                                            </div>
                                        </flux:tooltip>
                                    @endif
                                </div>
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Actions for {{ $row['name'] ?? '' }}" />

                                <flux:menu>
                                    @if (($row['exception_count'] ?? 0) > 0)
                                        <flux:menu.item icon="exclamation-triangle" href="#" x-on:click.prevent>
                                            View exceptions ({{ $row['exception_count'] }})
                                        </flux:menu.item>
                                    @endif
                                    <flux:menu.item icon="arrows-right-left" href="#" x-on:click.prevent>
                                        View transaction history
                                    </flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Exceptions --}}
    @if ($exceptions !== [])
        <flux:card data-tour="stock-reconciliation.exceptions">
            <div class="mb-4 flex items-start justify-between gap-4">
                <div>
                    <flux:heading size="lg" level="3">Ledger exceptions</flux:heading>
                    <flux:text size="sm">Entries and batches whose numbers do not add up.</flux:text>
                </div>
                <flux:badge size="sm" color="red" class="shrink-0 tabular-nums">{{ number_format(count($exceptions)) }}</flux:badge>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column sortable>Issue</flux:table.column>
                    <flux:table.column sortable>Item</flux:table.column>
                    <flux:table.column>Batch</flux:table.column>
                    <flux:table.column sortable>Date</flux:table.column>
                    <flux:table.column align="end">Expected</flux:table.column>
                    <flux:table.column align="end">Actual</flux:table.column>
                    <flux:table.column align="end">Difference</flux:table.column>
                    <flux:table.column>Details</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($exceptions as $ex)
                        <flux:table.row :key="'demo-ex-'.$loop->index">
                            <flux:table.cell>
                                <flux:badge size="sm" color="red">{{ $kinds[$ex['kind'] ?? ''] ?? ($ex['kind'] ?? '') }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                <flux:link href="#" x-on:click.prevent variant="ghost" class="font-medium">{{ $ex['item_name'] ?? '' }}</flux:link>
                            </flux:table.cell>
                            <flux:table.cell>{{ $ex['batch_number'] ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">{{ $ex['occurred_at'] ?? '' }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ ($ex['expected'] ?? null) === null ? '—' : number_format((int) $ex['expected']) }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ ($ex['actual'] ?? null) === null ? '—' : number_format((int) $ex['actual']) }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums font-medium text-red-600 dark:text-red-400">{{ ($ex['difference'] ?? null) === null ? '—' : $signed($ex['difference']) }}</flux:table.cell>
                            <flux:table.cell class="min-w-64 whitespace-normal">{{ $ex['message'] ?? '' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif
</div>

@php
    $exceptionsTip = $exceptions !== []
        ? ['anchor' => 'stock-reconciliation.exceptions', 'title' => 'Ledger exceptions', 'description' => 'Individual entries and batches whose numbers do not add up, such as a broken running balance or a batch that does not match its receipts. Fix a real discrepancy with a new adjustment, never by editing history.', 'side' => 'top']
        : ['anchor' => 'stock-reconciliation.all-good', 'title' => 'Ledger exceptions', 'description' => 'Every item balances, so there is nothing to fix. If anything were off, a Ledger exceptions table would appear here listing balance breaks, batches that do not add up, receipt or issuance mismatches and negative stock. Expired stock is not an exception: it is tracked on Expiration Monitoring.', 'side' => 'bottom'];
@endphp

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'stock-reconciliation.kpis', 'title' => 'Does the stock add up?', 'description' => 'For each item, opening + received − issued ± adjusted should equal what is actually on hand. These tiles count the items that balance, come up short or overflow.', 'side' => 'bottom'],
    ['anchor' => 'stock-reconciliation.expected', 'through' => 'stock-reconciliation.variance', 'title' => 'Expected vs actual', 'description' => 'Expected is worked out from the ledger. Actual is the stock the batches really hold. Variance is the difference: red is short, amber is overflow.'],
    ['anchor' => 'stock-reconciliation.status', 'title' => 'Status per item', 'description' => 'Balanced means every unit is accounted for. Short or Overflow means something moved without a matching ledger entry.'],
    $exceptionsTip,
    ['anchor' => 'stock-reconciliation.filters', 'title' => 'Pick a period', 'description' => 'Check any period, category or location, or show only the items with a problem. Export saves the result as a PDF or Excel file.'],
]" />

{{-- Replica of livewire/monitoring/stock-monitoring.blade.php (tiles and item list), followed by condensed copies of
     Expiration Monitoring, Transaction History and Audit Logs. Fed by $demo. Read-only: no wire: actions. --}}
@php
    use App\Enums\StockStatus;

    $tileCounts = collect($demo['tiles'] ?? [])->mapWithKeys(fn ($tile) => [strtolower((string) ($tile['label'] ?? '')) => (int) ($tile['count'] ?? 0)]);
    $total = max(1, $tileCounts->sum());
    $tiles = [
        StockStatus::Out->value => ['icon' => 'x-circle', 'text' => 'text-red-600 dark:text-red-400'],
        StockStatus::Critical->value => ['icon' => 'exclamation-triangle', 'text' => 'text-orange-600 dark:text-orange-400'],
        StockStatus::Reorder->value => ['icon' => 'shopping-cart', 'text' => 'text-amber-600 dark:text-amber-400'],
        StockStatus::Healthy->value => ['icon' => 'check-circle', 'text' => 'text-emerald-600 dark:text-emerald-400'],
    ];
@endphp

<div class="flex flex-col gap-6">
    <flux:card variant="default">
        <flux:heading size="xl" level="2">Stock Monitoring</flux:heading>
        <flux:text class="mt-1">
            Usable, committed and free stock per item against its thresholds. Expand an item to see its batches in issue order.
        </flux:text>
    </flux:card>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-tour="monitoring.tiles">
        @foreach (StockStatus::cases() as $case)
            @php
                $tile = $tiles[$case->value] ?? ['icon' => 'circle-stack', 'text' => 'text-zinc-500'];
                $count = $tileCounts[strtolower($case->label())] ?? 0;
                $pct = (int) round($count / $total * 100);
            @endphp
            <flux:card size="sm" class="flex h-full flex-col gap-2">
                <div class="flex items-center justify-between gap-2">
                    <flux:text size="sm">{{ $case->label() }}</flux:text>
                    <flux:icon :name="$tile['icon']" variant="micro" @class([$tile['text'] => $count > 0, 'text-zinc-400' => $count === 0]) />
                </div>
                <div class="flex items-baseline gap-2">
                    <flux:heading size="xl" @class(['tabular-nums', $tile['text'].'!' => $count > 0 && $case !== StockStatus::Healthy])>
                        {{ number_format($count) }}
                    </flux:heading>
                    <flux:text size="sm">{{ Str::plural('item', $count) }} · {{ $pct }}%</flux:text>
                </div>
                <flux:text size="sm" class="text-zinc-500 dark:text-zinc-400">{{ $case->description() }}</flux:text>
            </flux:card>
        @endforeach
    </div>

    <flux:card>
        <flux:table data-tour="monitoring.stock">
            <flux:table.columns>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column class="min-w-40">Usable Stock</flux:table.column>
                <flux:table.column align="end">Committed</flux:table.column>
                <flux:table.column align="end">Free</flux:table.column>
                <flux:table.column align="end">Usage / Day</flux:table.column>
                <flux:table.column align="end">Days of Cover</flux:table.column>
                <flux:table.column>Next Expiry</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($demo['stock'] ?? [] as $row)
                    <flux:table.row :key="'demo-stock-'.$loop->index">
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $row['item'] ?? '' }}</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'">{{ $row['status_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell class="tabular-nums">
                            <span class="font-medium text-zinc-800 dark:text-white">{{ $row['usable'] ?? 0 }}
                                <span class="font-normal text-zinc-400">{{ $row['unit'] ?? '' }}</span></span>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ empty($row['committed']) ? '—' : $row['committed'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums font-medium">{{ $row['free'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['usage_per_day'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['days_of_cover'] ?? 'No usage' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $row['next_expiry'] ?? '—' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <div class="grid gap-6 xl:grid-cols-2">
        <flux:card data-tour="monitoring.expiring">
            <flux:heading size="lg">Expiration Monitoring</flux:heading>
            <flux:text class="mt-1 mb-4">Batches that have expired or will expire soon.</flux:text>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Item / Batch</flux:table.column>
                    <flux:table.column>Expiration</flux:table.column>
                    <flux:table.column align="end">Remaining</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($demo['expiring'] ?? [] as $row)
                        <flux:table.row :key="'demo-expiring-'.$loop->index">
                            <flux:table.cell>
                                <flux:text variant="strong" class="font-medium">{{ $row['item'] ?? '' }}</flux:text>
                                <flux:text size="sm">{{ $row['batch_number'] ?? '' }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">
                                {{ $row['expiration_date'] ?? '' }}
                                <flux:text size="sm">{{ is_numeric($row['days_left'] ?? null) ? $row['days_left'].' '.Str::plural('day', (int) $row['days_left']).' left' : ($row['days_left'] ?? '') }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $row['qty'] ?? 0 }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>

        <flux:card data-tour="monitoring.audit">
            <flux:heading size="lg">Audit Logs</flux:heading>
            <flux:text class="mt-1 mb-4">Who changed what on property documents, settings and other records.</flux:text>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>When</flux:table.column>
                    <flux:table.column>User</flux:table.column>
                    <flux:table.column>Event</flux:table.column>
                    <flux:table.column>Record</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($demo['audit'] ?? [] as $row)
                        <flux:table.row :key="'demo-audit-'.$loop->index">
                            <flux:table.cell class="whitespace-nowrap">{{ $row['date'] ?? '' }}</flux:table.cell>
                            <flux:table.cell>{{ $row['user'] ?? '' }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" color="zinc">{{ $row['event'] ?? '' }}</flux:badge></flux:table.cell>
                            <flux:table.cell>{{ $row['subject'] ?? '' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    </div>

    <flux:card data-tour="monitoring.ledger">
        <flux:heading size="lg">Transaction History</flux:heading>
        <flux:text class="mt-1 mb-4">Every stock movement, in order, with the balance it left behind.</flux:text>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>Date</flux:table.column>
                <flux:table.column>Type</flux:table.column>
                <flux:table.column>Item</flux:table.column>
                <flux:table.column align="end">Quantity</flux:table.column>
                <flux:table.column align="end">Balance After</flux:table.column>
                <flux:table.column>Reference</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($demo['ledger'] ?? [] as $row)
                    @php $qty = (string) ($row['quantity'] ?? '0'); @endphp
                    <flux:table.row :key="'demo-ledger-'.$loop->index">
                        <flux:table.cell class="whitespace-nowrap">{{ $row['date'] ?? '' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['type_color'] ?? 'zinc'">{{ $row['type_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>{{ $row['item'] ?? '' }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:text inline :color="str_starts_with($qty, '-') ? 'red' : 'green'" class="font-medium tabular-nums">{{ $qty }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['balance_after'] ?? '' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['reference'] ?? '' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'monitoring.tiles', 'title' => 'Stock health at a glance', 'description' => 'Items are Healthy, Reorder, Critical or Out against their thresholds. When an item gets worse, staff with stock alerts on get one email.', 'side' => 'bottom'],
    ['anchor' => 'monitoring.stock', 'title' => 'Usable, committed and free', 'description' => 'Usable is unexpired stock on hand. Committed is approved but not yet released. Free is what you can still promise.', 'side' => 'top'],
    ['anchor' => 'nav.monitoring-expiration', 'title' => 'Expiration Monitoring', 'description' => 'Its own page under Monitoring in the main menu. Expired batches are never issued, so write them off with an adjustment.', 'side' => 'right'],
    ['anchor' => 'monitoring.expiring', 'title' => 'Expiring batches', 'description' => 'Batches that expire soon or already have, so you can use or write them off in time.', 'side' => 'top'],
    ['anchor' => 'nav.monitoring-ledger', 'title' => 'Transaction History', 'description' => 'The stock ledger. Reports and Stock Monitoring are all built from it.', 'side' => 'right'],
    ['anchor' => 'monitoring.ledger', 'title' => 'The ledger', 'description' => 'Every receipt, issuance and adjustment writes one signed entry with the balance after it.', 'side' => 'top'],
    ['anchor' => 'nav.monitoring-reports', 'title' => 'Reports', 'description' => 'Charts and summaries for any date range, built from the same ledger.', 'side' => 'right'],
    ['anchor' => 'monitoring.audit', 'title' => 'Audit logs', 'description' => 'An append-only trail of who changed property documents, settings and other records, and why.', 'side' => 'top'],
]" />

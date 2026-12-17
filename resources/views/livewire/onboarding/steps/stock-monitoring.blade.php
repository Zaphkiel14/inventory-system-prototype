{{-- Replica of livewire/monitoring/stock-monitoring.blade.php, with the item named by $demo['detail']['item_code'] expanded to show
     livewire/monitoring/partials/stock-detail.blade.php. Fed by $demo. Read-only: no Livewire actions. --}}
@php
    use App\Enums\StockStatus;
    use App\Livewire\Monitoring\StockMonitoring;

    $counts = $demo['counts'] ?? [];
    $total = array_sum($counts);

    $tiles = [
        StockStatus::Out->value => ['icon' => 'x-circle', 'text' => 'text-red-600! dark:text-red-400!'],
        StockStatus::Critical->value => ['icon' => 'exclamation-triangle', 'text' => 'text-orange-700! dark:text-orange-400!'],
        StockStatus::Reorder->value => ['icon' => 'shopping-cart', 'text' => 'text-amber-700! dark:text-amber-400!'],
        StockStatus::Healthy->value => ['icon' => 'check-circle', 'text' => 'text-emerald-700! dark:text-emerald-400!'],
    ];

    // Literal classes for the stock bar so Tailwind compiles them.
    $barColor = [
        'red' => 'bg-red-500 dark:bg-red-400',
        'orange' => 'bg-orange-500 dark:bg-orange-400',
        'amber' => 'bg-amber-500 dark:bg-amber-400',
        'green' => 'bg-emerald-500 dark:bg-emerald-400',
    ];

    $detail = $demo['detail'] ?? [];
    $movement = $detail['movement'] ?? ['received' => 0, 'issued' => 0, 'adjusted' => 0];
    $detailReorder = (int) ($detail['reorder_level'] ?? 0);
    $trend = array_map(fn ($r) => [...$r, 'reorder' => $detailReorder], $detail['trend'] ?? []);
    $hasTrend = collect($trend)->contains(fn ($r) => ($r['balance'] ?? 0) > 0);
    $detailBatches = $detail['batches'] ?? [];

    // Point the days-of-cover tip at a row that has a figure, not "No usage".
    $coverIndex = collect($demo['items'] ?? [])->search(fn ($i) => ($i['cover_days'] ?? null) !== null);
    $coverIndex = $coverIndex === false ? 0 : $coverIndex;
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <flux:card variant="default">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <flux:heading size="xl" level="2">Stock Monitoring</flux:heading>
                <flux:text class="mt-1">
                    Usable, committed and free stock per item against its thresholds. Expand an item to see its batches in issue order.
                </flux:text>
            </div>

            <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down">Export</flux:button>
        </div>
    </flux:card>

    {{-- Status tiles --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-tour="stock-monitoring.tiles">
        @foreach (StockStatus::cases() as $case)
            @php
                $tile = $tiles[$case->value];
                $count = (int) ($counts[$case->value] ?? 0);
                $pct = $total ? round($count / $total * 100) : 0;
            @endphp
            <button type="button" class="rounded-xl text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                <flux:card size="sm" class="flex h-full flex-col gap-2 hover:bg-zinc-50 dark:hover:bg-white/5">
                    <div class="flex items-center justify-between gap-2">
                        <flux:text size="sm">{{ $case->label() }}</flux:text>
                        <flux:icon :name="$tile['icon']" variant="micro" @class([$tile['text'] => $count > 0, 'text-zinc-400' => $count === 0]) />
                    </div>

                    <div class="flex items-baseline gap-2">
                        <flux:heading size="xl" @class(['tabular-nums', $tile['text'] => $count > 0 && $case !== StockStatus::Healthy])>
                            {{ number_format($count) }}
                        </flux:heading>
                        <flux:text size="sm">{{ Str::plural('item', $count) }} · {{ $pct }}%</flux:text>
                    </div>

                    <flux:text size="sm" class="text-zinc-500 dark:text-zinc-400">{{ $case->description() }}</flux:text>
                </flux:card>
            </button>
        @endforeach
    </div>

    {{-- Item list --}}
    <flux:card>
        <div class="mb-4 flex flex-col gap-2 lg:flex-row lg:items-center">
            <div class="lg:flex-1">
                <flux:input aria-label="Search items" icon="magnifying-glass" size="sm" placeholder="Search item name or code" />
            </div>

            <div class="flex flex-wrap items-center gap-2" data-tour="stock-monitoring.filters">
                <flux:select size="sm" class="w-full sm:w-48" aria-label="Status">
                    <flux:select.option value="">All statuses</flux:select.option>
                    <flux:select.option value="attention">Needs attention</flux:select.option>
                    @foreach (StockStatus::cases() as $case)
                        <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select size="sm" class="w-full sm:w-48" aria-label="Category">
                    <flux:select.option value="">All categories</flux:select.option>
                    @foreach ($demo['categories'] ?? [] as $name)
                        <flux:select.option value="{{ $loop->index }}">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select size="sm" class="w-full sm:w-48" aria-label="Sort">
                    @foreach (StockMonitoring::SORTS as $key => $label)
                        <flux:select.option value="{{ $key }}">Sort: {{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-8"><span class="sr-only">Expand</span></flux:table.column>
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
                @foreach ($demo['items'] ?? [] as $item)
                    @php
                        $reorder = (int) ($item['reorder_level'] ?? 0);
                        $available = (int) ($item['available'] ?? 0);
                        $scale = max(1, $reorder * 2);
                        $fill = min(100, $available / $scale * 100);
                        $cover = $item['cover_days'] ?? null;
                        $isOpen = $detail !== [] && ($item['item_code'] ?? null) === ($detail['item_code'] ?? null);
                    @endphp

                    <flux:table.row :key="'demo-item-'.$loop->index" class="hover:bg-zinc-50 dark:hover:bg-white/5">
                        <flux:table.cell>
                            <span @class(['inline-flex', 'rotate-90' => $isOpen]) aria-hidden="true">
                                <flux:icon.chevron-right variant="micro" class="text-zinc-400" />
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $item['name'] ?? '' }}</div>
                            @php $cats = (string) ($item['categories'] ?? ''); @endphp
                            <flux:text size="sm" class="max-w-56 truncate">
                                {{ $item['item_code'] ?? '' }}{{ $cats !== '' ? ' · '.$cats : '' }}
                            </flux:text>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge size="sm" :color="$item['status_color'] ?? 'zinc'">{{ $item['status_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>

                        <flux:table.cell :data-tour="$loop->first ? 'stock-monitoring.usable' : null">
                            <div class="flex items-baseline justify-between gap-2 tabular-nums">
                                <span class="font-medium text-zinc-800 dark:text-white">{{ number_format($available) }}
                                    <span class="font-normal text-zinc-400">{{ $item['unit'] ?? '' }}</span></span>
                                <span class="text-xs text-zinc-400">reorder {{ number_format($reorder) }}</span>
                            </div>
                            <div class="relative mt-1.5 h-1.5 rounded-full bg-zinc-100 dark:bg-white/10">
                                <div class="h-full rounded-full {{ $barColor[$item['status_color'] ?? 'green'] ?? $barColor['green'] }}" style="width: {{ $fill }}%"></div>
                                <div class="absolute -top-0.5 h-2.5 w-px bg-zinc-400 dark:bg-zinc-500" style="left: 50%"></div>
                            </div>
                            @if (($item['expired'] ?? 0) > 0)
                                <div class="mt-1 text-xs text-red-600 dark:text-red-400">+{{ number_format((int) $item['expired']) }} expired on hand</div>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums" :data-tour="$loop->first ? 'stock-monitoring.committed' : null">
                            {{ ! empty($item['committed']) ? number_format((int) $item['committed']) : '—' }}
                        </flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums font-medium">{{ number_format((int) ($item['free'] ?? 0)) }}</flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums">{{ $item['daily_usage'] ?? '—' }}</flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums" :data-tour="$loop->index === $coverIndex ? 'stock-monitoring.cover' : null">
                            @if ($cover === null)
                                <span class="text-zinc-400">No usage</span>
                            @else
                                <span @class([
                                    'font-medium',
                                    'text-red-600 dark:text-red-400' => $cover <= 7,
                                    'text-amber-700 dark:text-amber-400' => $cover > 7 && $cover <= 30,
                                ])>{{ number_format((int) $cover) }} {{ Str::plural('day', (int) $cover) }}</span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap">
                            @if (! empty($item['next_expiry']))
                                <span @class(['text-amber-700 dark:text-amber-400' => ! empty($item['next_expiry_soon'])])>{{ $item['next_expiry'] }}</span>
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>

                    @if ($isOpen)
                        <flux:table.row :key="'demo-detail-'.$loop->index">
                            <flux:table.cell colspan="9" class="bg-zinc-50 p-0! dark:bg-white/[0.03]">
                                <div class="grid gap-6 p-4 2xl:grid-cols-5" data-tour="stock-monitoring.detail">

                                    {{-- Balance trend + movement --}}
                                    <div class="flex flex-col gap-4 2xl:col-span-2">
                                        <div>
                                            <flux:heading size="sm">On-hand balance · last {{ StockMonitoring::TREND_DAYS }} days</flux:heading>
                                            <flux:text size="sm">Includes expired stock still on the shelf. The dashed line is the reorder level.</flux:text>
                                        </div>

                                        @if ($hasTrend)
                                            <x-chart :value="$trend" class="h-44">
                                                <x-chart.area field="balance" class="text-sky-500 dark:text-sky-400" />
                                                <x-chart.line field="balance" label="On hand" curve="linear" class="text-sky-500 dark:text-sky-400" />
                                                <x-chart.line field="reorder" label="Reorder level" curve="linear" :width="1" dashed class="text-amber-500 dark:text-amber-400" />
                                                <x-chart.axis axis="x" field="date" :format="['month' => 'short', 'day' => 'numeric']" />
                                                <x-chart.axis axis="y" :format="['notation' => 'compact']" />
                                                <x-chart.cursor />
                                                <x-chart.tooltip :format="['dateStyle' => 'medium']" />
                                            </x-chart>
                                        @else
                                            <x-reports.empty icon="chart-bar" message="No stock on hand in this window." class="h-44" />
                                        @endif

                                        <div class="grid grid-cols-3 gap-3">
                                            @foreach ([
                                                ['Received', (int) ($movement['received'] ?? 0), '+'],
                                                ['Issued', (int) ($movement['issued'] ?? 0), '−'],
                                                ['Adjusted', (int) ($movement['adjusted'] ?? 0), ($movement['adjusted'] ?? 0) > 0 ? '+' : '−'],
                                            ] as [$label, $value, $sign])
                                                <div class="rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-white/5">
                                                    <flux:text size="sm">{{ $label }}</flux:text>
                                                    <div class="font-semibold tabular-nums text-zinc-800 dark:text-white">
                                                        {{ $value ? $sign : '' }}{{ number_format(abs($value)) }}
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>

                                        <flux:text size="sm">
                                            Minimum {{ number_format((int) ($detail['minimum_stock'] ?? 0)) }} ·
                                            Reorder level {{ number_format($detailReorder) }} ·
                                            Stock value {{ $detail['stock_value'] ?? '0.00' }} ·
                                            Last received {{ $detail['last_received'] ?? 'never' }}
                                        </flux:text>
                                    </div>

                                    {{-- Batches in issue order --}}
                                    <div class="flex flex-col gap-3 2xl:col-span-3" data-tour="stock-monitoring.batches">
                                        <div class="flex items-start justify-between gap-4">
                                            <div>
                                                <flux:heading size="sm">Batches in issue order</flux:heading>
                                                <flux:text size="sm">
                                                    {{ ($detail['method'] ?? 'FEFO') === 'FEFO' ? 'First expiring, first out' : 'First in, first out' }}.
                                                    @if (! empty($detail['committed']))
                                                        {{ number_format((int) $detail['committed']) }} {{ $detail['unit'] ?? '' }} already promised to approved requests.
                                                    @endif
                                                </flux:text>
                                            </div>
                                            <flux:badge size="sm" color="zinc">{{ $detail['method'] ?? 'FEFO' }}</flux:badge>
                                        </div>

                                        @if (count($detailBatches))
                                            <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white dark:border-white/10 dark:bg-white/5">
                                                <table class="w-full text-sm">
                                                    <thead>
                                                        <tr class="border-b border-zinc-200 text-left text-xs text-zinc-500 dark:border-white/10 dark:text-zinc-400">
                                                            <th class="px-3 py-2 font-medium">#</th>
                                                            <th class="px-3 py-2 font-medium">Batch / Lot</th>
                                                            <th class="px-3 py-2 font-medium">Location / Received</th>
                                                            <th class="px-3 py-2 text-right font-medium">Remaining</th>
                                                            <th class="px-3 py-2 text-right font-medium">Reserved</th>
                                                            <th class="px-3 py-2 font-medium">Expires</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-zinc-100 dark:divide-white/5">
                                                        @foreach ($detailBatches as $row)
                                                            @php
                                                                $expired = ! empty($row['expired']);
                                                                $soon = ! $expired && ! empty($row['soon']);
                                                            @endphp
                                                            <tr wire:key="demo-batch-{{ $loop->index }}" @class(['opacity-70' => $expired])>
                                                                <td class="px-3 py-2">
                                                                    @if ($expired)
                                                                        <flux:badge size="sm" color="red">Expired</flux:badge>
                                                                    @elseif (($row['order'] ?? null) === 1)
                                                                        <flux:badge size="sm" color="emerald">Next out</flux:badge>
                                                                    @else
                                                                        <span class="tabular-nums text-zinc-500 dark:text-zinc-400">{{ $row['order'] ?? '' }}</span>
                                                                    @endif
                                                                </td>
                                                                <td class="px-3 py-2">
                                                                    <div class="text-zinc-800 dark:text-white">{{ $row['batch_number'] ?? '—' }}</div>
                                                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['lot_number'] ?? '—' }}</div>
                                                                </td>
                                                                <td class="px-3 py-2">
                                                                    <div class="text-zinc-600 dark:text-zinc-300">{{ $row['location'] ?? '—' }}</div>
                                                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $row['received_at'] ?? '' }}</div>
                                                                </td>
                                                                <td class="px-3 py-2 text-right tabular-nums text-zinc-800 dark:text-white">
                                                                    {{ number_format((int) ($row['remaining'] ?? 0)) }}
                                                                    <span class="text-xs text-zinc-400">/ {{ number_format((int) ($row['received'] ?? 0)) }}</span>
                                                                </td>
                                                                <td class="px-3 py-2 text-right tabular-nums">
                                                                    @if (! empty($row['reserved']))
                                                                        <span class="font-medium text-sky-600 dark:text-sky-400">{{ number_format((int) $row['reserved']) }}</span>
                                                                    @else
                                                                        <span class="text-zinc-400">—</span>
                                                                    @endif
                                                                </td>
                                                                <td @class([
                                                                    'whitespace-nowrap px-3 py-2',
                                                                    'text-red-600 dark:text-red-400' => $expired,
                                                                    'text-amber-700 dark:text-amber-400' => $soon,
                                                                    'text-zinc-600 dark:text-zinc-300' => ! $expired && ! $soon,
                                                                ])>{{ $row['expiration_date'] ?? '—' }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>

                                            @if (collect($detailBatches)->contains('expired', true))
                                                <flux:text size="sm">
                                                    Expired batches are never issued.
                                                    <flux:link href="#" x-on:click.prevent>Write them off</flux:link>
                                                    on the Expiration Monitoring page.
                                                </flux:text>
                                            @endif
                                        @else
                                            <x-reports.empty icon="archive-box-x-mark" message="No batches with stock left." class="h-32" />
                                        @endif
                                    </div>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endif
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'stock-monitoring.tiles', 'title' => 'Stock health at a glance', 'description' => 'Every active item is Healthy, Reorder, Critical or Out against its thresholds. When an item gets worse, staff with stock alerts on get one email. Click a tile to filter the list.', 'side' => 'bottom'],
    ['anchor' => 'stock-monitoring.usable', 'title' => 'Usable stock', 'description' => 'Unexpired stock on hand. The bar fills to twice the reorder level, and the tick in the middle marks the reorder level itself.'],
    ['anchor' => 'stock-monitoring.committed', 'title' => 'Committed and free', 'description' => 'Committed is approved but not yet released. Free is usable minus committed: what you can still promise to new requests.'],
    ['anchor' => 'stock-monitoring.cover', 'title' => 'Days of cover', 'description' => 'How long the free stock lasts at the recent daily usage. Red means a week or less, amber a month or less.'],
    ['anchor' => 'stock-monitoring.batches', 'title' => 'Batches in issue order', 'description' => 'Expand an item to see the order issuance will draw from its batches: first expiring first for items that expire, otherwise first in. Expired batches are never issued.', 'side' => 'top'],
    ['anchor' => 'stock-monitoring.filters', 'title' => 'Filter and sort', 'description' => 'Show only the items that need attention, narrow by category, or sort by urgency, days of cover, lowest stock or name.'],
]" />

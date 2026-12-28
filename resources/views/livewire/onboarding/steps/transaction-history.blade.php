{{-- Replica of livewire/monitoring/transaction-history.blade.php, fed by $demo. Read-only: no Livewire actions. --}}
@php
    use App\Enums\InventoryTransactionType;
    use App\Livewire\Monitoring\TransactionHistory;

    $totals = array_merge(['entries' => 0, 'in' => 0, 'out' => 0, 'net' => 0], $demo['totals'] ?? []);
    $period = $demo['period'] ?? null;
@endphp

<div class="flex flex-col gap-6">

    {{-- Header --}}
    <flux:card variant="default">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <flux:heading size="xl" level="2">Transaction History</flux:heading>
                <flux:text class="mt-1">
                    Every receipt, issuance and adjustment in the inventory ledger
                    @if ($period)
                        from <span class="font-medium text-zinc-800 dark:text-white">{{ $period['from'] ?? '' }}</span>
                        to <span class="font-medium text-zinc-800 dark:text-white">{{ $period['to'] ?? '' }}</span>.
                    @else
                        across all time.
                    @endif
                </flux:text>
            </div>

            <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down" data-tour="transaction-history.export">
                Export
            </flux:button>
        </div>
    </flux:card>

    {{-- Totals for the current filters --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-tour="transaction-history.totals">
        @foreach ([
            ['Entries', number_format((int) $totals['entries']), 'queue-list', null],
            ['Units in', '+'.number_format((int) $totals['in']), 'arrow-down-tray', 'text-emerald-700! dark:text-emerald-400!'],
            ['Units out', '−'.number_format((int) $totals['out']), 'arrow-up-tray', 'text-sky-700! dark:text-sky-300!'],
            ['Net change', ($totals['net'] > 0 ? '+' : ($totals['net'] < 0 ? '−' : '')).number_format(abs((int) $totals['net'])), 'scale', $totals['net'] < 0 ? 'text-red-600! dark:text-red-400!' : null],
        ] as [$label, $value, $icon, $tone])
            <flux:card size="sm" class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-2">
                    <flux:text size="sm">{{ $label }}</flux:text>
                    <flux:icon :name="$icon" variant="micro" class="text-zinc-400" />
                </div>
                <flux:heading size="xl" @class(['tabular-nums', $tone])>{{ $value }}</flux:heading>
            </flux:card>
        @endforeach
    </div>

    {{-- Ledger --}}
    <flux:card>
        <div class="mb-4 space-y-3">
            <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
                <div class="lg:flex-1">
                    <flux:input aria-label="Search transactions" icon="magnifying-glass" size="sm"
                        placeholder="Search item, batch, lot, delivery, PO, issuance or request no." data-tour="transaction-history.search" />
                </div>

                <div class="flex flex-wrap items-center gap-2" data-tour="transaction-history.filters">
                    <flux:select size="sm" class="w-full sm:w-40" aria-label="Period">
                        @foreach (TransactionHistory::RANGES as $key => $label)
                            <flux:select.option value="{{ $key }}" :selected="$key === '30'">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select size="sm" class="w-full sm:w-36" aria-label="Type">
                        <flux:select.option value="">All types</flux:select.option>
                        @foreach (InventoryTransactionType::cases() as $case)
                            <flux:select.option value="{{ $case->key() }}">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:select size="sm" class="w-full sm:w-32" aria-label="Direction">
                        <flux:select.option value="">In &amp; out</flux:select.option>
                        <flux:select.option value="in">Stock in</flux:select.option>
                        <flux:select.option value="out">Stock out</flux:select.option>
                    </flux:select>

                    <flux:select size="sm" class="w-full sm:w-44" aria-label="Recorded by">
                        <flux:select.option value="">Anyone</flux:select.option>
                        @foreach ($demo['users'] ?? [] as $person)
                            <flux:select.option value="{{ $loop->index }}">{{ $person }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>
        </div>

        <flux:table data-tour="transaction-history.ledger">
            <flux:table.columns>
                <flux:table.column sortable>Date</flux:table.column>
                <flux:table.column sortable>Type</flux:table.column>
                <flux:table.column sortable>Item / Batch</flux:table.column>
                <flux:table.column align="end">Quantity</flux:table.column>
                <flux:table.column align="end">Balance After</flux:table.column>
                <flux:table.column>Reference</flux:table.column>
                <flux:table.column sortable>Recorded by</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['transactions'] ?? [] as $t)
                    @php $qty = (int) ($t['quantity'] ?? 0); @endphp
                    <flux:table.row :key="'demo-txn-'.$loop->index">
                        <flux:table.cell class="whitespace-nowrap">
                            <div class="text-zinc-800 dark:text-white">{{ $t['date'] ?? '' }}</div>
                            <flux:text size="sm">{{ $t['time'] ?? '' }}</flux:text>
                        </flux:table.cell>

                        <flux:table.cell>
                            @if (! empty($t['type_label']))
                                <flux:badge size="sm" :color="$t['type_color'] ?? 'zinc'" :icon="$t['type_icon'] ?? null">{{ $t['type_label'] }}</flux:badge>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:link href="#" x-on:click.prevent variant="ghost" class="font-medium">{{ $t['item'] ?? '' }}</flux:link>
                            <flux:text size="sm">
                                {{ $t['item_code'] ?? '' }}
                                @if (! empty($t['batch_number'])) · {{ $t['batch_number'] }} @endif
                            </flux:text>
                        </flux:table.cell>

                        <flux:table.cell align="end" class="whitespace-nowrap tabular-nums" :data-tour="$loop->first ? 'transaction-history.quantity' : null">
                            <span @class([
                                'font-semibold',
                                'text-emerald-700! dark:text-emerald-400!' => $qty > 0,
                                'text-red-600! dark:text-red-400!' => $qty < 0,
                            ])>{{ $qty > 0 ? '+' : ($qty < 0 ? '−' : '') }}{{ number_format(abs($qty)) }}</span>
                            <span class="text-zinc-400">{{ $t['unit'] ?? '' }}</span>
                        </flux:table.cell>

                        <flux:table.cell align="end" class="tabular-nums" :data-tour="$loop->first ? 'transaction-history.balance' : null">{{ number_format((int) ($t['balance_after'] ?? 0)) }}</flux:table.cell>

                        <flux:table.cell class="max-w-72" :data-tour="$loop->first ? 'transaction-history.reference' : null">
                            @if (! empty($t['reference_label']))
                                <div class="truncate text-zinc-800 dark:text-white">{{ $t['reference_label'] }}</div>
                                @if (filled($t['reference_detail'] ?? null))
                                    <flux:text size="sm" class="truncate" :title="$t['reference_detail']">{{ $t['reference_detail'] }}</flux:text>
                                @endif
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="whitespace-nowrap">{{ $t['user'] ?? '—' }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</div>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'transaction-history.ledger', 'title' => 'The ledger', 'description' => 'Every receipt, issuance and adjustment writes one entry here. It is the source of truth: Reports, Stock Monitoring and Reconciliation are all built from it.', 'side' => 'top'],
    ['anchor' => 'transaction-history.quantity', 'through' => 'transaction-history.balance', 'title' => 'Signed quantity and balance', 'description' => 'Green adds stock and red takes it away. Balance After is the item\'s total on hand right after that entry.'],
    ['anchor' => 'transaction-history.reference', 'title' => 'Source document', 'description' => 'Each entry links back to what caused it: the delivery, the issuance and request, or the adjustment and its reason.'],
    ['anchor' => 'transaction-history.totals', 'title' => 'Totals for your filters', 'description' => 'Entries, units in, units out and the net change for whatever period and filters you have chosen.', 'side' => 'bottom'],
    ['anchor' => 'transaction-history.filters', 'title' => 'Filter the ledger', 'description' => 'Pick a period, a transaction type, stock in or out, or the person who recorded it. Export saves the filtered entries as a PDF or Excel file.'],
]" />

<?php

namespace App\Livewire\Monitoring;

use App\Enums\ExportColumnType;
use App\Enums\InventoryTransactionType;
use App\Livewire\Concerns\ClampsPerPage;
use App\Livewire\Concerns\ExportsTables;
use App\Livewire\Concerns\ReadsAddressIds;
use App\Livewire\Concerns\SortsTable;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\StockIssuances;
use App\Models\StockReceipts;
use App\Models\User;
use App\Services\Inventory\TransactionReferences;
use App\Support\InventoryCache;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The inventory ledger: every receipt, issuance and adjustment, searchable by
 * item, batch and the document that caused it, with totals and PDF / Excel export.
 *
 * Deferred: the page paints a skeleton first and loads the ledger in a request
 * fired straight after paint.
 *
 * @property-read array{0: CarbonInterface, 1: CarbonInterface}|null $period
 * @property-read array{entries: int, in: int, out: int, net: int} $totals
 * @property-read LengthAwarePaginator<int, InventoryTransactions> $transactions
 * @property-read EloquentCollection<int, User> $users
 */
#[Defer]
#[Title('Transaction History')]
class TransactionHistory extends Component
{
    use ClampsPerPage;
    use ExportsTables;
    use ReadsAddressIds;
    use SortsTable;
    use WithPagination;

    public const RANGES = [
        'today' => 'Today',
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        '365' => 'Last 12 months',
        'all' => 'All time',
        'custom' => 'Custom range',
    ];

    #[Url(except: '')]
    public string $search = '';

    /** '' or an InventoryTransactionType key (receipt, issuance, adjustment). */
    #[Url(except: '')]
    public string $type = '';

    /** '', 'in' or 'out'. */
    #[Url(except: '')]
    public string $direction = '';

    #[Url(except: '')]
    public string $user = '';

    #[Url(except: '30')]
    public string $range = '30';

    #[Url(except: null)]
    public ?string $from = null;

    #[Url(except: null)]
    public ?string $to = null;

    /** '' is newest first. */
    #[Url(except: '')]
    public string $sortBy = '';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    /** Limits the ledger to one item (linked from the Items page). */
    #[Url(except: null)]
    public mixed $item = null;

    public int $perPage = 25;

    public function mount(): void
    {
        $this->sanitizeFilters();
    }

    public function updated(string $property): void
    {
        if ($property === 'range') {
            if ($this->range === 'custom' && blank($this->from) && blank($this->to)) {
                $this->from = today()->subDays(29)->toDateString();
                $this->to = today()->toDateString();
            }

            if ($this->range !== 'custom') {
                $this->reset('from', 'to');
            }
        }

        $this->sanitizeFilters();
        $this->resetPage();
    }

    protected function sanitizeFilters(): void
    {
        $this->item = $this->addressId($this->item);

        if (! array_key_exists($this->range, self::RANGES)) {
            $this->range = '30';
        }

        if ($this->type !== '' && ! InventoryTransactionType::fromKey($this->type)) {
            $this->type = '';
        }

        if (! in_array($this->direction, ['', 'in', 'out'], true)) {
            $this->direction = '';
        }

        if ($this->user !== '' && ! ctype_digit($this->user)) {
            $this->user = '';
        }

        $this->sanitizeSort();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'type', 'direction', 'user', 'range', 'from', 'to', 'sortBy', 'sortDirection', 'item');
        $this->resetPage();
    }

    public function clearItem(): void
    {
        $this->item = null;
        unset($this->itemFilter);
        $this->resetPage();
    }

    #[Computed]
    public function itemFilter(): ?InventoryItems
    {
        $id = $this->addressId($this->item);

        return $id ? InventoryItems::query()->find($id) : null;
    }

    /* ------------------------------------------------------------------ */
    /* Query */
    /* ------------------------------------------------------------------ */

    /**
     * Start and end of the selected range, or null for "all time".
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}|null
     */
    #[Computed]
    public function period(): ?array
    {
        if ($this->range === 'all') {
            return null;
        }

        if ($this->range === 'custom') {
            $start = $this->parseDate($this->from);
            $end = $this->parseDate($this->to);

            if (! $start && ! $end) {
                return null;
            }

            $start ??= Carbon::create(1970);
            $end ??= today();

            if ($start->gt($end)) {
                [$start, $end] = [$end, $start];
            }

            return [$start->startOfDay(), $end->endOfDay()];
        }

        $days = $this->range === 'today' ? 1 : (int) $this->range;

        return [today()->subDays($days - 1)->startOfDay(), today()->endOfDay()];
    }

    protected function parseDate(?string $value): ?CarbonInterface
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The filtered ledger query (no ordering), shared by the table, totals and export.
     *
     * @return Builder<InventoryTransactions>
     */
    protected function filtered(): Builder
    {
        $query = InventoryTransactions::query();

        if ($period = $this->period) {
            $query->whereBetween('inventory_transactions.created_at', $period);
        }

        if ($type = InventoryTransactionType::fromKey($this->type)) {
            $query->where('inventory_transactions.type', $type->value);
        }

        match ($this->direction) {
            'in' => $query->where('inventory_transactions.quantity', '>', 0),
            'out' => $query->where('inventory_transactions.quantity', '<', 0),
            default => null,
        };

        if ($this->item !== null) {
            $query->where('inventory_transactions.inventory_item_id', $this->item);
        }

        if ($this->user !== '') {
            $query->where('inventory_transactions.user_id', (int) $this->user);
        }

        if (($term = trim($this->search)) !== '') {
            $like = "%{$term}%";

            $query->where(fn (Builder $q) => $q
                ->whereHas('inventoryItem', fn (Builder $i) => $i->where('name', 'like', $like)->orWhere('item_code', 'like', $like))
                ->orWhereHas('inventoryBatch', fn (Builder $b) => $b->where('batch_number', 'like', $like)->orWhere('lot_number', 'like', $like))
                // The document behind the entry: delivery / PO no., issuance no., request no.
                ->orWhere(fn (Builder $r) => $r
                    ->where('reference_type', StockReceipts::class)
                    ->whereIn('reference_id', StockReceipts::query()
                        ->where('reference_number', 'like', $like)
                        ->orWhere('purchase_order_number', 'like', $like)
                        ->select('id')))
                ->orWhere(fn (Builder $r) => $r
                    ->where('reference_type', StockIssuances::class)
                    ->whereIn('reference_id', StockIssuances::query()
                        ->where('issuance_number', 'like', $like)
                        ->orWhereHas('requisition', fn (Builder $req) => $req->where('request_number', 'like', $like))
                        ->select('id'))));
        }

        return $query;
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'created_at' => 'Date',
            'type' => 'Type',
            'item' => 'Item',
            'user' => 'Recorded By',
        ];
    }

    /**
     * Entries that tie on a column read newest first.
     *
     * @param  Builder<InventoryTransactions>  $query
     * @return Builder<InventoryTransactions>
     */
    protected function applySort(Builder $query): Builder
    {
        $direction = $this->sortDirection();

        match ($this->sortColumn()) {
            'type' => $query->orderBy('inventory_transactions.type', $direction),
            'item' => $query->orderBy(InventoryItems::query()->select('name')->whereColumn('inventory_items.id', 'inventory_transactions.inventory_item_id'), $direction),
            'user' => $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'inventory_transactions.user_id'), $direction),
            default => null,
        };

        $time = match ($this->sortColumn()) {
            'created_at' => $direction,
            default => 'desc',
        };

        return $query->orderBy('inventory_transactions.created_at', $time)->orderBy('inventory_transactions.id', $time);
    }

    /**
     * One page of the filtered ledger. Items, batches, users and the source
     * documents are loaded in one query each; the row count comes from totals()
     * so the filtered set isn't counted twice.
     *
     * @return LengthAwarePaginator<int, InventoryTransactions>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        $page = $this->applySort($this->filtered())
            ->with(['inventoryItem:id,name,item_code,unit', 'inventoryBatch:id,batch_number,lot_number', 'user:id,name'])
            ->paginate($this->perPage, total: $this->totals['entries']);

        $references = $this->resolveReferences($page->getCollection());
        $page->getCollection()->each(fn (InventoryTransactions $t) => $t->setAttribute(
            'reference', $references[$t->reference_type.':'.$t->reference_id] ?? null,
        ));

        return $page;
    }

    /**
     * Totals for everything the filters match (not just the current page).
     *
     * @return array{entries: int, in: int, out: int, net: int}
     */
    #[Computed]
    public function totals(): array
    {
        $row = $this->filtered()
            ->selectRaw('count(*) as entries')
            ->selectRaw('coalesce(sum(case when quantity > 0 then quantity else 0 end), 0) as units_in')
            ->selectRaw('coalesce(sum(case when quantity < 0 then -quantity else 0 end), 0) as units_out')
            ->toBase()
            ->first();

        return [
            'entries' => (int) $row->entries,
            'in' => (int) $row->units_in,
            'out' => (int) $row->units_out,
            'net' => (int) $row->units_in - (int) $row->units_out,
        ];
    }

    /** @return EloquentCollection<int, User> */
    #[Computed]
    public function users(): EloquentCollection
    {
        return InventoryCache::transactionUsers();
    }

    /**
     * Look up the document behind each entry, one query per document type.
     *
     * @param  Collection<int, InventoryTransactions>  $transactions
     * @return array<string, array{label: string, detail: ?string, url: string}>
     */
    protected function resolveReferences(Collection $transactions): array
    {
        return app(TransactionReferences::class)->resolve($transactions);
    }

    /* ------------------------------------------------------------------ */
    /* Export */
    /* ------------------------------------------------------------------ */

    public function exportPdf(): ?StreamedResponse
    {
        return $this->exportFiltered('pdf');
    }

    public function exportXlsx(): ?StreamedResponse
    {
        return $this->exportFiltered('xlsx');
    }

    protected function exportSlug(): string
    {
        return 'transaction-history';
    }

    protected function exportRowCount(): int
    {
        $this->sanitizeFilters();

        return $this->filtered()->count();
    }

    /**
     * @param  'pdf'|'xlsx'  $format
     */
    protected function exportFiltered(string $format): ?StreamedResponse
    {
        return $this->exportTable($format, fn (): array => [
            'title' => 'Transaction History',
            'filters' => $this->filterLines(),
            'summary' => [
                'Entries' => number_format($this->totals['entries']),
                'Units in' => number_format($this->totals['in']),
                'Units out' => number_format($this->totals['out']),
                'Net units' => ExportColumnType::SignedInteger->display($this->totals['net']),
            ],
            'sections' => [[
                'heading' => null,
                'columns' => [
                    ['header' => 'Date', 'type' => ExportColumnType::DateTime],
                    ['header' => 'Type', 'type' => ExportColumnType::Text],
                    ['header' => 'Item Code', 'type' => ExportColumnType::Text],
                    ['header' => 'Item', 'type' => ExportColumnType::Text],
                    ['header' => 'Batch No.', 'type' => ExportColumnType::Text],
                    ['header' => 'Lot No.', 'type' => ExportColumnType::Text, 'pdf' => false],
                    ['header' => 'Quantity', 'type' => ExportColumnType::SignedInteger],
                    ['header' => 'Unit', 'type' => ExportColumnType::Text],
                    ['header' => 'Balance After', 'type' => ExportColumnType::Integer],
                    ['header' => 'Reference', 'type' => ExportColumnType::Text],
                    ['header' => 'Details', 'type' => ExportColumnType::Text, 'pdf' => false],
                    ['header' => 'Recorded By', 'type' => ExportColumnType::Text],
                ],
                'rows' => $this->exportRows(),
            ]],
        ]);
    }

    /**
     * Every ledger entry the filters match, in the table's order.
     *
     * @return list<list<mixed>>
     */
    protected function exportRows(): array
    {
        $rows = [];

        $this->applySort($this->filtered())
            ->with(['inventoryItem:id,name,item_code,unit', 'inventoryBatch:id,batch_number,lot_number', 'user:id,name'])
            // Read 500 rows per query; each group of 500 resolves its
            // reference documents together (one query per document type).
            ->lazy(500)
            ->chunk(500)
            ->each(function (LazyCollection $chunk) use (&$rows): void {
                $transactions = $chunk->collect();
                $references = $this->resolveReferences($transactions);

                foreach ($transactions as $t) {
                    $reference = $references[$t->reference_type.':'.$t->reference_id] ?? null;

                    $rows[] = [
                        $t->created_at,
                        $t->type->label(),
                        $t->inventoryItem?->item_code,
                        $t->inventoryItem?->name,
                        $t->inventoryBatch?->batch_number,
                        $t->inventoryBatch?->lot_number,
                        (int) $t->quantity,
                        $t->inventoryItem?->unit,
                        (int) $t->balance_after,
                        $reference['label'] ?? null,
                        $reference['detail'] ?? null,
                        $t->user?->name,
                    ];
                }
            });

        return $rows;
    }

    /**
     * @return list<string>
     */
    protected function filterLines(): array
    {
        $period = $this->period;
        $type = InventoryTransactionType::fromKey($this->type);

        return array_values(array_filter([
            'Period: '.self::RANGES[$this->range].($period ? ' ('.$period[0]->format('M d, Y').' – '.$period[1]->format('M d, Y').')' : ''),
            $type ? 'Type: '.$type->label() : null,
            match ($this->direction) {
                'in' => 'Direction: Stock in',
                'out' => 'Direction: Stock out',
                default => null,
            },
            $this->user !== '' ? 'User: '.($this->users->firstWhere('id', (int) $this->user)->name ?? '#'.$this->user) : null,
            $this->searchFilterLine($this->search),
            match ($this->sortColumn()) {
                null => 'Order: Newest first',
                'created_at' => 'Order: '.($this->sortDirection() === 'asc' ? 'Oldest first' : 'Newest first'),
                default => $this->sortFilterLine('Newest first'),
            },
        ]));
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.monitoring.placeholders.transaction-history');
    }

    public function render(): View
    {
        return view('livewire.monitoring.transaction-history');
    }
}

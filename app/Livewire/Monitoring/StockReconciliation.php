<?php

namespace App\Livewire\Monitoring;

use App\Enums\ExportColumnType;
use App\Livewire\Concerns\ClampsPerPage;
use App\Livewire\Concerns\ExportsTables;
use App\Livewire\Concerns\SortsTable;
use App\Services\Inventory\StockReconciliation as ReconciliationService;
use App\Support\InventoryCache;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Read-only audit proving every unit of stock is accounted for.
 *
 * Deferred: the page paints a skeleton first and runs the reconciliation (a
 * full ledger walk for the exception checks) in a request fired straight after
 * paint. Rows are paged in memory on purpose: the status filter, each row's
 * exception count and totals() all need every in-scope item reconciled.
 *
 * @phpstan-import-type ReconciliationRow from ReconciliationService
 *
 * @property-read array{0: CarbonInterface, 1: CarbonInterface} $period
 * @property-read Collection<int, ReconciliationRow> $rows
 * @property-read LengthAwarePaginator<int, ReconciliationRow> $pagedRows
 * @property-read Collection<int, array<string, mixed>> $exceptions
 * @property-read LengthAwarePaginator<int, array<string, mixed>> $pagedExceptions
 * @property-read Collection<int, array<string, mixed>> $itemExceptions
 * @property-read array{items: int, balanced: int, short: int, overflow: int, unverified: int, variance_units: int} $totals
 * @property-read array<int, string> $categories
 * @property-read array<int, string> $locations
 * @property-read bool $asOfToday
 */
#[Defer]
#[Title('Stock Reconciliation')]
class StockReconciliation extends Component
{
    use ClampsPerPage;
    use ExportsTables;
    use SortsTable;
    use WithPagination;

    public const RANGES = [
        'today' => 'Today',
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        'mtd' => 'Month to date',
        'ytd' => 'Year to date',
        'custom' => 'Custom range',
    ];

    public const STATUSES = [
        'all' => 'All items',
        'short' => 'Short',
        'overflow' => 'Overflow',
        'balanced' => 'Balanced',
        'exceptions' => 'With exceptions',
    ];

    /** Exception kinds: [full label, short badge label, plain-language explanation]. */
    public const EXCEPTION_KINDS = [
        'balance_break' => ['Running balance break', 'Balance break', 'A ledger entry\'s balance after does not equal the previous balance plus its quantity.'],
        'batch_unbalanced' => ['Batch does not add up', 'Batch', 'Received + adjusted − issued for the batch does not equal what the batch holds.'],
        'receipt_mismatch' => ['Receipt mismatch', 'Receipt', 'The batch has no Receipt entry, or its Receipt entries do not total the received quantity.'],
        'issuance_mismatch' => ['Issuance mismatch', 'Issuance', 'Issuance records drawing from the batch do not match the Issuance entries in the ledger.'],
        'negative_stock' => ['Negative stock', 'Negative', 'A ledger balance or a batch quantity dropped below zero.'],
    ];

    #[Url]
    public string $range = '30';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    #[Url]
    public ?int $category = null;

    #[Url]
    public ?int $location = null;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'all';

    public int $perPage = 10;

    /** '' is by item name. */
    public string $sortBy = '';

    public string $sortDirection = 'asc';

    /** The exceptions card's order; '' is by item, then date. */
    public string $exceptionSortBy = '';

    public string $exceptionSortDirection = 'asc';

    /** Paginator name and page size of the "Ledger exceptions" card. */
    public const EXCEPTIONS_PAGE_NAME = 'exceptionsPage';

    public const EXCEPTIONS_PER_PAGE = 25;

    /** Item whose exceptions the flyout shows. */
    public ?int $exceptionItem = null;

    protected ?ReconciliationService $service = null;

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
        $this->resetPage(self::EXCEPTIONS_PAGE_NAME);
    }

    protected function sanitizeFilters(): void
    {
        if (! array_key_exists($this->range, self::RANGES)) {
            $this->range = '30';
        }

        if (! array_key_exists($this->status, self::STATUSES)) {
            $this->status = 'all';
        }

        if ($this->category !== null && $this->category <= 0) {
            $this->category = null;
        }

        if ($this->location !== null && $this->location <= 0) {
            $this->location = null;
        }
    }

    public function clearFilters(): void
    {
        $this->reset('range', 'from', 'to', 'category', 'location', 'search', 'status', 'sortBy', 'sortDirection', 'exceptionSortBy', 'exceptionSortDirection');
        $this->resetPage();
        $this->resetPage(self::EXCEPTIONS_PAGE_NAME);
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'item' => 'Item',
            'variance' => 'Variance',
            'status' => 'Status',
        ];
    }

    /** @return array<string, string> */
    public function exceptionSortOptions(): array
    {
        return [
            'issue' => 'Issue',
            'item' => 'Item',
            'date' => 'Date',
        ];
    }

    /** sort() for the exceptions card, which pages on its own. */
    public function sortExceptions(string $column): void
    {
        if ($column === '') {
            $this->reset('exceptionSortBy', 'exceptionSortDirection');
        } elseif (! array_key_exists($column, $this->exceptionSortOptions())) {
            return;
        } elseif ($this->exceptionSortBy === $column) {
            $this->exceptionSortDirection = $this->exceptionSortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->exceptionSortBy = $column;
            $this->exceptionSortDirection = 'asc';
        }

        $this->resetPage(self::EXCEPTIONS_PAGE_NAME);
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    #[Computed]
    public function period(): array
    {
        $end = today()->endOfDay();

        $start = match ($this->range) {
            'today' => today(),
            'mtd' => today()->startOfMonth(),
            'ytd' => today()->startOfYear(),
            'custom' => $this->parseDate($this->from) ?? $this->parseDate($this->to) ?? today()->subDays(29),
            default => today()->subDays((int) $this->range - 1),
        };

        if ($this->range === 'custom') {
            $end = ($this->parseDate($this->to) ?? $this->parseDate($this->from) ?? today())->endOfDay();
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        return [$start->startOfDay(), $end];
    }

    protected function parseDate(?string $value): ?CarbonInterface
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{category: ?int, location: ?int, search: ?string, status: string}
     */
    protected function filters(): array
    {
        return [
            'category' => $this->category,
            'location' => $this->location,
            'search' => trim($this->search) !== '' ? trim($this->search) : null,
            'status' => $this->status,
        ];
    }

    protected function service(): ReconciliationService
    {
        return $this->service ??= app(ReconciliationService::class);
    }

    /** @return Collection<int, ReconciliationRow> */
    #[Computed]
    public function rows(): Collection
    {
        $rows = $this->service()->summary($this->period, $this->filters());
        $column = $this->sortColumn();

        if ($column === null) {
            return $rows;
        }

        $statusRank = ['short' => 0, 'overflow' => 1, 'unverified' => 2, 'balanced' => 3];
        $value = fn (array $row): mixed => match ($column) {
            'variance' => $row['variance'],
            'status' => $statusRank[$row['status']] ?? count($statusRank),
            default => mb_strtolower($row['name']),
        };
        $sign = $this->sortDirection() === 'asc' ? 1 : -1;

        // Unverified rows have no variance and stay last in both directions.
        return $rows->sort(function (array $a, array $b) use ($value, $sign): int {
            $first = $value($a);
            $second = $value($b);

            return (($first === null) <=> ($second === null))
                ?: $sign * ($first <=> $second)
                ?: (mb_strtolower($a['name']) <=> mb_strtolower($b['name']))
                ?: ($a['item_id'] <=> $b['item_id']);
        })->values();
    }

    /**
     * The exceptions in the card's chosen order, for the card and the export.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function sortedExceptions(): Collection
    {
        $column = array_key_exists($this->exceptionSortBy, $this->exceptionSortOptions()) ? $this->exceptionSortBy : null;

        if ($column === null) {
            return $this->exceptions;
        }

        $kindRank = array_flip(array_keys(self::EXCEPTION_KINDS));
        $value = fn (array $exception): mixed => match ($column) {
            'issue' => $kindRank[$exception['kind']] ?? count($kindRank),
            'date' => $exception['occurred_at']?->getTimestamp(),
            default => mb_strtolower((string) $exception['item_name']),
        };
        $sign = $this->exceptionSortDirection === 'desc' ? -1 : 1;

        // Ties keep the default order (item, then date): sort() is stable.
        return $this->exceptions
            ->sort(fn (array $a, array $b): int => $sign * ($value($a) <=> $value($b)))
            ->values();
    }

    /** @return LengthAwarePaginator<int, ReconciliationRow> */
    #[Computed]
    public function pagedRows(): LengthAwarePaginator
    {
        $rows = $this->rows;
        $last = max(1, (int) ceil($rows->count() / $this->perPage));
        $page = min(max(1, $this->getPage()), $last);

        if ($page !== $this->getPage()) {
            $this->setPage($page);
        }

        return new LengthAwarePaginator(
            $rows->forPage($page, $this->perPage)->values(),
            $rows->count(),
            $this->perPage,
            $page,
            ['path' => request()->url(), 'pageName' => 'page'],
        );
    }

    /**
     * Every exception in scope. Counts and badges read this full list; only
     * the "Ledger exceptions" card pages through it (pagedExceptions()).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function exceptions(): Collection
    {
        return $this->service()->exceptions($this->period, $this->filters());
    }

    /**
     * One page of the "Ledger exceptions" card, on its own paginator
     * (EXCEPTIONS_PAGE_NAME) so it pages independently of the item rows.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    #[Computed]
    public function pagedExceptions(): LengthAwarePaginator
    {
        $exceptions = $this->sortedExceptions();
        $current = $this->getPage(self::EXCEPTIONS_PAGE_NAME);
        $last = max(1, (int) ceil($exceptions->count() / self::EXCEPTIONS_PER_PAGE));
        $page = min(max(1, $current), $last);

        if ($page !== $current) {
            $this->setPage($page, self::EXCEPTIONS_PAGE_NAME);
        }

        return new LengthAwarePaginator(
            $exceptions->forPage($page, self::EXCEPTIONS_PER_PAGE)->values(),
            $exceptions->count(),
            self::EXCEPTIONS_PER_PAGE,
            $page,
            ['path' => request()->url(), 'pageName' => self::EXCEPTIONS_PAGE_NAME],
        );
    }

    public function showExceptions(int $itemId): void
    {
        $this->exceptionItem = $itemId;

        Flux::modal('item-exceptions')->show();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function itemExceptions(): Collection
    {
        if ($this->exceptionItem === null) {
            return collect();
        }

        return $this->exceptions()->where('item_id', $this->exceptionItem)->values();
    }

    /** @return array{items: int, balanced: int, short: int, overflow: int, unverified: int, variance_units: int} */
    #[Computed]
    public function totals(): array
    {
        return $this->service()->totals($this->rows);
    }

    /** @return array<int, string> */
    #[Computed]
    public function categories(): array
    {
        return InventoryCache::categories()->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    #[Computed]
    public function locations(): array
    {
        return InventoryCache::storageLocations()->pluck('name', 'id')->all();
    }

    #[Computed]
    public function asOfToday(): bool
    {
        return $this->period[1]->toDateString() >= today()->toDateString();
    }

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
        return 'stock-reconciliation';
    }

    /** Both formats list the item rows and the ledger exceptions. */
    protected function exportRowCount(): int
    {
        $this->sanitizeFilters();

        return $this->rows->count() + $this->exceptions->count();
    }

    /**
     * @param  'pdf'|'xlsx'  $format
     */
    protected function exportFiltered(string $format): ?StreamedResponse
    {
        return $this->exportTable($format, fn (): array => [
            'title' => 'Stock Reconciliation',
            'filters' => $this->filterLines(),
            'summary' => [
                'Items checked' => number_format($this->totals['items']),
                'Balanced' => number_format($this->totals['balanced']),
                'Short' => number_format($this->totals['short']),
                'Overflow' => number_format($this->totals['overflow']),
                'Unverified' => number_format($this->totals['unverified']),
                'Exceptions' => number_format($this->exceptions->count()),
                'Net variance' => ($this->totals['variance_units'] > 0 ? '+' : '').number_format($this->totals['variance_units']).' units',
            ],
            'sections' => [
                [
                    'heading' => 'Items',
                    'empty' => 'No items to reconcile.',
                    ...($this->rows->isEmpty() ? [] : ['footer' => $this->itemTotals()]),
                    'columns' => [
                        ['header' => 'Item', 'type' => ExportColumnType::Text],
                        ['header' => 'Unit', 'type' => ExportColumnType::Text],
                        ['header' => 'Opening', 'type' => ExportColumnType::Integer],
                        ['header' => 'Received', 'type' => ExportColumnType::Integer],
                        ['header' => 'Issued', 'type' => ExportColumnType::Integer],
                        ['header' => 'Adjusted', 'type' => ExportColumnType::SignedInteger],
                        ['header' => 'Expected', 'type' => ExportColumnType::Integer],
                        ['header' => 'Actual', 'type' => ExportColumnType::Integer],
                        ['header' => 'Variance', 'type' => ExportColumnType::SignedInteger],
                        ['header' => 'Status', 'type' => ExportColumnType::Text],
                        ['header' => 'Exceptions', 'type' => ExportColumnType::Integer],
                    ],
                    'rows' => array_values($this->rows->map(fn (array $row): array => [
                        $row['name'],
                        $row['unit'],
                        $row['opening'],
                        $row['received'],
                        $row['issued'],
                        $row['adjusted'],
                        $row['expected'],
                        $row['actual'],
                        $row['variance'],
                        ucfirst($row['status']),
                        $row['exception_count'],
                    ])->all()),
                ],
                [
                    'heading' => 'Exceptions',
                    'empty' => 'No ledger exceptions found.',
                    'columns' => [
                        ['header' => 'Issue', 'type' => ExportColumnType::Text],
                        ['header' => 'Item', 'type' => ExportColumnType::Text],
                        ['header' => 'Batch', 'type' => ExportColumnType::Text],
                        ['header' => 'Date', 'type' => ExportColumnType::DateTime],
                        ['header' => 'Expected', 'type' => ExportColumnType::Integer],
                        ['header' => 'Actual', 'type' => ExportColumnType::Integer],
                        ['header' => 'Difference', 'type' => ExportColumnType::SignedInteger],
                        ['header' => 'Details', 'type' => ExportColumnType::Text],
                    ],
                    'rows' => array_values($this->sortedExceptions()->map(fn (array $exception): array => [
                        self::EXCEPTION_KINDS[$exception['kind']][0] ?? $exception['kind'],
                        $exception['item_name'],
                        $exception['batch_number'],
                        $exception['occurred_at'],
                        $exception['expected'],
                        $exception['actual'],
                        $exception['difference'],
                        $exception['message'],
                    ])->all()),
                ],
            ],
        ]);
    }

    /**
     * The totals row under the items, one value per column. The PDF prints
     * these; the xlsx sums the columns that have a number here.
     *
     * @return list<string|int|null>
     */
    protected function itemTotals(): array
    {
        // Unverified rows have no actual or variance; sum() counts them as 0.
        $sum = fn (string $key): int => (int) $this->rows->sum($key);

        return ['Total', null, $sum('opening'), $sum('received'), $sum('issued'), $sum('adjusted'), $sum('expected'), $sum('actual'), $sum('variance'), null, $sum('exception_count')];
    }

    /**
     * @return list<string>
     */
    protected function filterLines(): array
    {
        return array_values(array_filter([
            'Period: '.self::RANGES[$this->range].' ('.$this->period[0]->format('M d, Y').' – '.$this->period[1]->format('M d, Y').')',
            $this->category ? 'Category: '.($this->categories[$this->category] ?? '#'.$this->category) : null,
            $this->location ? 'Location: '.($this->locations[$this->location] ?? '#'.$this->location) : null,
            $this->searchFilterLine($this->search),
            $this->sortColumn() === null ? null : $this->sortFilterLine('Item'),
            array_key_exists($this->exceptionSortBy, $this->exceptionSortOptions())
                ? 'Exceptions sort: '.$this->exceptionSortOptions()[$this->exceptionSortBy].($this->exceptionSortDirection === 'desc' ? ' (descending)' : ' (ascending)')
                : null,
            $this->status !== 'all' ? 'Status: '.self::STATUSES[$this->status] : null,
            $this->asOfToday ? null : 'Actual = ledger balance recorded at end of period (batches only hold current stock)',
            $this->totals['unverified'] > 0 ? 'Unverified: no per-location balance history for past dates.' : null,
        ]));
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.monitoring.placeholders.stock-reconciliation');
    }

    public function render(): View
    {
        return view('livewire.monitoring.stock-reconciliation');
    }
}

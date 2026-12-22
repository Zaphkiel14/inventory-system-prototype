<?php

namespace App\Livewire\Monitoring;

use App\Enums\ExportColumnType;
use App\Enums\StockStatus;
use App\Livewire\Concerns\ClampsPerPage;
use App\Livewire\Concerns\ExportsTables;
use App\Livewire\Concerns\SortsTable;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Services\Inventory\StockFigures;
use App\Support\InventoryCache;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Item-level stock monitoring: usable, committed and free stock against each
 * item's thresholds, how long it will last at the recent usage rate, and a
 * drill-down into the item's batches in the order issuance will draw them.
 *
 * Deferred: the page paints a skeleton first and loads the (heavy) rows in a
 * request fired straight after paint.
 *
 * @property-read Collection<int, InventoryItems> $rows
 * @property-read EloquentCollection<int, InventoryCategories> $categories
 * @property-read array<int, array{minimum_stock: int, reorder_level: int, available_qty: int, committed_qty: int, usable_batches: int, next_expiry: ?string, expired_qty: int, issued_recent: int, last_received_at: ?string, value: float}> $figures
 */
#[Defer]
#[Title('Stock Monitoring')]
class StockMonitoring extends Component
{
    use ClampsPerPage;
    use ExportsTables;
    use SortsTable;
    use WithPagination;

    /** Days of issuance history used for the usage rate and days of cover. */
    public const USAGE_DAYS = StockFigures::USAGE_DAYS;

    /** Days of balance history shown in the item drill-down (StockDetail). */
    public const TREND_DAYS = StockFigures::TREND_DAYS;

    #[Url(except: '')]
    public string $search = '';

    /** '' (all), 'attention' (anything not healthy) or a StockStatus value. */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $category = '';

    /** '' is most urgent first. */
    #[Url(except: '')]
    public string $sortBy = '';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    #[Url(except: null)]
    public ?int $expanded = null;

    public int $perPage = 15;

    public function mount(): void
    {
        $this->sanitizeFilters();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'category', 'sortBy', 'sortDirection'], true)) {
            $this->sanitizeFilters();
            $this->resetPage();
        }
    }

    protected function sanitizeFilters(): void
    {
        $statuses = ['', 'attention', ...array_column(StockStatus::cases(), 'value')];

        if (! in_array($this->status, $statuses, true)) {
            $this->status = '';
        }

        $this->sanitizeSort();

        if ($this->category !== '' && ! ctype_digit($this->category)) {
            $this->category = '';
        }
    }

    public function filterStatus(string $status): void
    {
        $this->status = $this->status === $status ? '' : $status;
        $this->sanitizeFilters();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'category', 'sortBy', 'sortDirection');
        $this->resetPage();
    }

    /* ------------------------------------------------------------------ */
    /* Item rows */
    /* ------------------------------------------------------------------ */

    /**
     * Stock figures for every active item, keyed by item id. This is the
     * heavy part (one aggregate subquery per figure), so it is cached under
     * the ledger version: any stock movement, batch or item change rebuilds it.
     * Plain arrays only (the cache refuses objects).
     *
     * @return array<int, array{minimum_stock: int, reorder_level: int, available_qty: int, committed_qty: int, usable_batches: int, next_expiry: ?string, expired_qty: int, issued_recent: int, last_received_at: ?string, value: float}>
     */
    #[Computed]
    public function figures(): array
    {
        return app(StockFigures::class)->all();
    }

    /**
     * Active items matching the search and category, by name, with their
     * stock figures and status (unpaginated; status and sort are applied in
     * items(), since the status is derived from the figures).
     *
     * @return Collection<int, InventoryItems>
     */
    #[Computed]
    public function rows(): Collection
    {
        $figures = $this->figures;
        $service = app(StockFigures::class);

        return $this->matchingItems()
            ->with('inventoryCategory:inventory_categories.id,inventory_categories.name')
            ->orderBy('name')
            ->get()
            ->each(fn (InventoryItems $item) => $service->decorate($item, $figures[$item->id] ?? null));
    }

    /**
     * Active items matching the search and category.
     *
     * @return Builder<InventoryItems>
     */
    protected function matchingItems(): Builder
    {
        $term = trim($this->search);

        return InventoryItems::query()
            ->where('is_active', true)
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('item_code', 'like', "%{$term}%")))
            ->when($this->category !== '', fn (Builder $q) => $q
                ->whereHas('inventoryCategory', fn (Builder $c) => $c->whereKey((int) $this->category)));
    }

    /**
     * Item count per status across all active items (ignores the filters).
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        $counts = array_fill_keys(array_column(StockStatus::cases(), 'value'), 0);

        foreach ($this->figures as $f) {
            $counts[StockStatus::for($f['available_qty'], $f['minimum_stock'], $f['reorder_level'])->value]++;
        }

        return $counts;
    }

    /**
     * Every item the filters match, in the chosen order: what the table pages
     * through and the export lists.
     *
     * @return Collection<int, InventoryItems>
     */
    protected function sortedRows(): Collection
    {
        // Search and category are already applied in SQL by rows().
        $filtered = $this->rows
            ->when($this->status === 'attention', fn (Collection $c) => $c->filter(fn (InventoryItems $i) => $i->stock_status->needsReorder()))
            ->when(! in_array($this->status, ['', 'attention'], true), fn (Collection $c) => $c->filter(fn (InventoryItems $i) => $i->stock_status->value === $this->status));

        $column = $this->sortColumn();

        if ($column === null) {
            return $filtered->sortBy([
                fn (InventoryItems $a, InventoryItems $b) => $a->stock_status->urgency() <=> $b->stock_status->urgency(),
                fn (InventoryItems $a, InventoryItems $b) => ($a->available / max(1, $a->reorder_level)) <=> ($b->available / max(1, $b->reorder_level)),
                fn (InventoryItems $a, InventoryItems $b) => $a->name <=> $b->name,
            ])->values();
        }

        $value = fn (InventoryItems $i): mixed => match ($column) {
            'name' => mb_strtolower($i->name),
            'status' => $i->stock_status->urgency(),
            'available' => $i->available,
            'cover_days' => $i->cover_days,
            default => $i->next_expiry,
        };
        $sign = $this->sortDirection() === 'asc' ? 1 : -1;

        // Items with no cover or expiry stay last in both directions.
        return $filtered->sort(function (InventoryItems $a, InventoryItems $b) use ($value, $sign): int {
            $first = $value($a);
            $second = $value($b);

            return (($first === null) <=> ($second === null))
                ?: $sign * ($first <=> $second)
                ?: (mb_strtolower($a->name) <=> mb_strtolower($b->name))
                ?: ($a->id <=> $b->id);
        })->values();
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'name' => 'Item',
            'status' => 'Status',
            'available' => 'Usable stock',
            'cover_days' => 'Days of cover',
            'next_expiry' => 'Next expiry',
        ];
    }

    /** @return LengthAwarePaginator<int, InventoryItems> */
    #[Computed]
    public function items(): LengthAwarePaginator
    {
        $sorted = $this->sortedRows();
        $page = $this->getPage();

        return new LengthAwarePaginator(
            $sorted->forPage($page, $this->perPage),
            $sorted->count(),
            $this->perPage,
            $page,
            ['path' => request()->url(), 'pageName' => 'page'],
        );
    }

    /** @return EloquentCollection<int, InventoryCategories> */
    #[Computed]
    public function categories(): EloquentCollection
    {
        return InventoryCache::categories()->where('is_active', true)->values();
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
        return 'stock-monitoring';
    }

    protected function exportRowCount(): int
    {
        $this->sanitizeFilters();

        // The status comes from the stock figures, so filtering by it needs the rows.
        return $this->status === '' ? $this->matchingItems()->count() : $this->sortedRows()->count();
    }

    /**
     * @param  'pdf'|'xlsx'  $format
     */
    protected function exportFiltered(string $format): ?StreamedResponse
    {
        return $this->exportTable($format, function (): array {
            $items = $this->sortedRows();

            return [
                'title' => 'Stock Monitoring',
                'filters' => $this->filterLines(),
                'summary' => [
                    'Items' => number_format($items->count()),
                    'Usable stock value' => ExportColumnType::Money->display($items->sum('value')),
                ],
                'sections' => [[
                    'heading' => null,
                    'columns' => [
                        ['header' => 'Item Code', 'type' => ExportColumnType::Text],
                        ['header' => 'Item', 'type' => ExportColumnType::Text],
                        ['header' => 'Category', 'type' => ExportColumnType::Text],
                        ['header' => 'Status', 'type' => ExportColumnType::Text],
                        ['header' => 'Unit', 'type' => ExportColumnType::Text],
                        ['header' => 'Usable Stock', 'type' => ExportColumnType::Integer],
                        ['header' => 'Minimum', 'type' => ExportColumnType::Integer, 'pdf' => false],
                        ['header' => 'Reorder Level', 'type' => ExportColumnType::Integer],
                        ['header' => 'Committed', 'type' => ExportColumnType::Integer],
                        ['header' => 'Free', 'type' => ExportColumnType::Integer],
                        ['header' => 'Expired on Hand', 'type' => ExportColumnType::Integer],
                        ['header' => 'Usage / Day', 'type' => ExportColumnType::Decimal],
                        ['header' => 'Days of Cover', 'type' => ExportColumnType::Integer],
                        ['header' => 'Next Expiry', 'type' => ExportColumnType::Date],
                        ['header' => 'Last Received', 'type' => ExportColumnType::Date, 'pdf' => false],
                        ['header' => 'Value', 'type' => ExportColumnType::Money],
                    ],
                    'rows' => array_values($items->map(fn (InventoryItems $item): array => [
                        $item->item_code,
                        $item->name,
                        $item->inventoryCategory->pluck('name')->join(', '),
                        $item->stock_status->label(),
                        $item->unit,
                        $item->available,
                        (int) $item->minimum_stock,
                        (int) $item->reorder_level,
                        $item->committed,
                        $item->free,
                        $item->expired,
                        $item->daily_usage > 0 ? $item->daily_usage : null,
                        $item->cover_days,
                        $item->next_expiry,
                        $item->last_received_at,
                        $item->value,
                    ])->all()),
                ]],
            ];
        });
    }

    /**
     * @return list<string>
     */
    protected function filterLines(): array
    {
        $status = match ($this->status) {
            '' => null,
            'attention' => 'Needs attention',
            default => StockStatus::from($this->status)->label(),
        };

        return array_values(array_filter([
            'Stock as of '.today()->format('M d, Y'),
            $status ? 'Status: '.$status : null,
            $this->category !== '' ? 'Category: '.($this->categories->firstWhere('id', (int) $this->category)->name ?? '#'.$this->category) : null,
            $this->searchFilterLine($this->search),
            $this->sortFilterLine('Most urgent'),
        ]));
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.monitoring.placeholders.stock-monitoring');
    }

    public function render(): View
    {
        return view('livewire.monitoring.stock-monitoring');
    }
}

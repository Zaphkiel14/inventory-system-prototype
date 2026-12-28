<?php

namespace App\Livewire\Monitoring;

use App\Enums\AdjustmentType;
use App\Enums\InventoryTransactionType;
use App\Enums\RequisitionStatus;
use App\Models\InventoryItems;
use App\Services\Reports\ReportAnalytics;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Period reports over the ledger and current stock.
 *
 * Deferred: the page paints a skeleton first and runs the report queries in a
 * request fired straight after paint.
 *
 * @property-read ReportPeriod $reportPeriod
 * @property-read ReportAnalytics $analytics
 * @property-read array{0: CarbonInterface, 1: CarbonInterface} $period
 * @property-read array{0: CarbonInterface, 1: CarbonInterface} $previousPeriod
 * @property-read string $bucket
 * @property-read list<array{day: string, type: ?InventoryTransactionType, net: int, written_down: int, gross: int}> $ledgerDays
 * @property-read array{out: int, critical: int, reorder: int, healthy: int} $stockHealth
 * @property-read Collection<int, InventoryItems> $reorderItems
 */
#[Defer]
#[Title('Reports')]
class Reports extends Component
{
    /**
     * Range options => label.
     */
    public const RANGES = ReportPeriod::RANGES;

    #[Url]
    public string $range = '90';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public function mount(): void
    {
        $this->normalizeRange();
    }

    public function updatedRange(): void
    {
        $this->normalizeRange();

        if ($this->range === 'custom' && blank($this->from) && blank($this->to)) {
            $this->from = today()->subDays(29)->toDateString();
            $this->to = today()->toDateString();
        }

        if ($this->range !== 'custom') {
            $this->reset('from', 'to');
        }
    }

    protected function normalizeRange(): void
    {
        if (! array_key_exists($this->range, self::RANGES)) {
            $this->range = '90';
        }
    }

    /* ------------------------------------------------------------------ */
    /* Period + figures, delegated to the shared analytics service */
    /* ------------------------------------------------------------------ */

    #[Computed]
    public function reportPeriod(): ReportPeriod
    {
        return ReportPeriod::fromInput($this->range, $this->from, $this->to);
    }

    #[Computed]
    public function analytics(): ReportAnalytics
    {
        return app(ReportAnalytics::class);
    }

    /**
     * Start and end of the selected period (whole days, inclusive).
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    #[Computed]
    public function period(): array
    {
        return $this->reportPeriod->bounds();
    }

    /**
     * The equal-length period immediately before the selected one.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    #[Computed]
    public function previousPeriod(): array
    {
        return $this->reportPeriod->previousBounds();
    }

    /**
     * Chart granularity: daily for a month, weekly up to ~4 months, else monthly.
     */
    #[Computed]
    public function bucket(): string
    {
        return $this->reportPeriod->bucket;
    }

    /**
     * @return list<array{day: string, type: ?InventoryTransactionType, net: int, written_down: int, gross: int}>
     */
    #[Computed]
    public function ledgerDays(): array
    {
        return $this->analytics->ledgerDays($this->reportPeriod);
    }

    /**
     * @return array{stock_value: float, stock_units: int, expired_value: float, received: int, received_delta: ?float, issued: int, issued_delta: ?float, adjusted: int, adjusted_previous: int, needs_reorder: int, out_of_stock: int, expiring_soon: int}
     */
    #[Computed]
    public function summary(): array
    {
        return $this->analytics->summary($this->reportPeriod);
    }

    /**
     * @return list<array{date: string, received: int, issued: int, written_down: int}>
     */
    #[Computed]
    public function movement(): array
    {
        return $this->analytics->movement($this->reportPeriod);
    }

    /**
     * @return array{out: int, critical: int, reorder: int, healthy: int}
     */
    #[Computed]
    public function stockHealth(): array
    {
        return $this->analytics->stockHealth();
    }

    /**
     * Top 6 suppliers by value received in the period.
     *
     * @return Collection<int, array{supplier: string, value: float, units: int, donated_value: float, purchased_value: float, deliveries: int}>
     */
    #[Computed]
    public function receivingBySupplier(): Collection
    {
        return $this->analytics->receivingBySupplier($this->reportPeriod, 6);
    }

    /**
     * @return Collection<int, array{location: string, value: float, units: int}>
     */
    #[Computed]
    public function stockByLocation(): Collection
    {
        return $this->analytics->stockByLocation(8);
    }

    /**
     * @return Collection<int, array{item: string, units: int}>
     */
    #[Computed]
    public function topIssued(): Collection
    {
        return $this->analytics->topIssued($this->reportPeriod, 8);
    }

    /**
     * @return Collection<int, array{type: AdjustmentType, label: string, count: int, units: int}>
     */
    #[Computed]
    public function adjustmentsByType(): Collection
    {
        return $this->analytics->adjustmentsByType($this->reportPeriod);
    }

    /**
     * @return Collection<int, array{status: RequisitionStatus, label: string, count: int}>
     */
    #[Computed]
    public function requisitionsByStatus(): Collection
    {
        return $this->analytics->requisitionsByStatus($this->reportPeriod);
    }

    /**
     * @return Collection<int, InventoryItems>
     */
    #[Computed]
    public function reorderItems(): Collection
    {
        return $this->analytics->reorderItems();
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.monitoring.placeholders.reports');
    }

    public function render(): View
    {
        return view('livewire.monitoring.reports');
    }
}

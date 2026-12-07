<?php

namespace App\Services\Reports;

use App\Enums\AdjustmentType;
use App\Enums\InventoryTransactionType;
use App\Enums\ReportSection;
use App\Enums\RequisitionStatus;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Services\Inventory\StockMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Report figures shared by the Reports page, the exports and the API, so every
 * channel reads the same numbers. A null limit means no limit.
 */
class ReportAnalytics
{
    /** @var array<string, list<array{day: string, type: ?InventoryTransactionType, net: int, written_down: int, gross: int}>> */
    private array $ledgerCache = [];

    /**
     * Ledger units per day and type across the previous and the selected period,
     * aggregated in SQL. This one scan feeds the summary totals of both periods
     * and the movement chart, and is memoized per period.
     *
     * @return list<array{day: string, type: ?InventoryTransactionType, net: int, written_down: int, gross: int}>
     */
    public function ledgerDays(ReportPeriod $period): array
    {
        $key = $period->previousStart->toDateTimeString().'|'.$period->end->toDateTimeString();

        return $this->ledgerCache[$key] ??= array_values(
            InventoryTransactions::query()
                ->whereBetween('created_at', [$period->previousStart, $period->end])
                ->selectRaw('date(created_at) as day, type')
                ->selectRaw('sum(quantity) as net')
                ->selectRaw('sum(case when quantity < 0 then -quantity else 0 end) as written_down')
                ->selectRaw('sum(abs(quantity)) as gross')
                ->groupByRaw('date(created_at), type')
                ->toBase()
                ->get()
                ->map(fn (object $row): array => [
                    'day' => (string) $row->day,
                    'type' => InventoryTransactionType::tryFrom((int) $row->type),
                    'net' => (int) $row->net,
                    'written_down' => (int) $row->written_down,
                    'gross' => (int) $row->gross,
                ])
                ->all()
        );
    }

    /**
     * Ledger totals (received / issued / adjusted units) for a whole-day window,
     * matching StockMetrics::movementTotals() but read from ledgerDays().
     *
     * @return array{received: int, issued: int, adjusted: int}
     */
    protected function movementTotals(ReportPeriod $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $from = $start->toDateString();
        $to = $end->toDateString();

        $net = fn (InventoryTransactionType $type): int => (int) collect($this->ledgerDays($period))
            ->filter(fn (array $row) => $row['type'] === $type && $row['day'] >= $from && $row['day'] <= $to)
            ->sum('net');

        return [
            'received' => $net(InventoryTransactionType::Receipt),
            'issued' => abs($net(InventoryTransactionType::Issuance)),
            'adjusted' => $net(InventoryTransactionType::Adjustment),
        ];
    }

    /**
     * @return array{stock_value: float, stock_units: int, expired_value: float, received: int, received_delta: ?float, issued: int, issued_delta: ?float, adjusted: int, adjusted_previous: int, needs_reorder: int, out_of_stock: int, expiring_soon: int}
     */
    public function summary(ReportPeriod $period): array
    {
        $current = $this->movementTotals($period, $period->start, $period->end);
        $previous = $this->movementTotals($period, $period->previousStart, $period->previousEnd);

        // One round trip for the batch figures, each still defined by its own scope.
        $stock = DB::query()
            ->selectSub(InventoryBatches::query()->usable()->selectRaw('coalesce(sum(remaining_qty), 0)'), 'units')
            ->selectSub(InventoryBatches::query()->usable()->selectRaw('coalesce(sum(remaining_qty * unit_cost), 0)'), 'value')
            ->selectSub(InventoryBatches::query()->expired()->selectRaw('coalesce(sum(remaining_qty * unit_cost), 0)'), 'expired_value')
            ->selectSub(InventoryBatches::query()->expiringWithin(30)->selectRaw('count(*)'), 'expiring_soon')
            ->first();

        $health = $this->stockHealth();

        return [
            'stock_value' => (float) $stock->value,
            'stock_units' => (int) $stock->units,
            'expired_value' => (float) $stock->expired_value,
            'received' => $current['received'],
            'received_delta' => $this->delta($current['received'], $previous['received']),
            'issued' => $current['issued'],
            'issued_delta' => $this->delta($current['issued'], $previous['issued']),
            'adjusted' => $current['adjusted'],
            'adjusted_previous' => $previous['adjusted'],
            'needs_reorder' => $health['out'] + $health['critical'] + $health['reorder'],
            'out_of_stock' => $health['out'],
            'expiring_soon' => (int) $stock->expiring_soon,
        ];
    }

    /**
     * Percentage change from the previous period, or null when there's no baseline.
     */
    protected function delta(int|float $current, int|float $previous): ?float
    {
        if ($previous == 0) {
            return null;
        }

        return round(($current - $previous) / abs($previous) * 100, 1);
    }

    /**
     * Received / issued / written-down units per bucket, with empty buckets kept
     * so the time axis is continuous.
     *
     * @return list<array{date: string, received: int, issued: int, written_down: int}>
     */
    public function movement(ReportPeriod $period): array
    {
        $from = $period->start->toDateString();

        $rows = [];
        for ($cursor = CarbonImmutable::parse($period->bucketKey($period->start)); $cursor->lte($period->end); $cursor = match ($period->bucket) {
            'day' => $cursor->addDay(),
            'week' => $cursor->addWeek(),
            default => $cursor->addMonth(),
        }) {
            $rows[$cursor->toDateString()] = ['date' => $cursor->toDateString(), 'received' => 0, 'issued' => 0, 'written_down' => 0];
        }

        foreach ($this->ledgerDays($period) as $day) {
            // ledgerDays() also covers the previous period; the chart shows only this one.
            if ($day['day'] < $from) {
                continue;
            }

            $key = $period->bucketKey(CarbonImmutable::parse($day['day']));

            if (! isset($rows[$key])) {
                continue;
            }

            match ($day['type']) {
                InventoryTransactionType::Receipt => $rows[$key]['received'] += $day['net'],
                InventoryTransactionType::Issuance => $rows[$key]['issued'] += $day['gross'],
                InventoryTransactionType::Adjustment => $rows[$key]['written_down'] += $day['written_down'],
                default => null,
            };
        }

        return array_values($rows);
    }

    /**
     * Active items grouped by how their usable stock compares to their thresholds.
     *
     * @return array{out: int, critical: int, reorder: int, healthy: int}
     */
    public function stockHealth(): array
    {
        return app(StockMetrics::class)->stockHealth();
    }

    /**
     * Active items at or below their reorder level, most urgent first.
     *
     * @return Collection<int, InventoryItems>
     */
    public function reorderItems(?int $limit = null): Collection
    {
        $items = app(StockMetrics::class)->reorderItems();

        return $limit === null ? $items : $items->take($limit)->values();
    }

    /**
     * Value and units received per supplier in the period, biggest value first.
     *
     * @return Collection<int, array{supplier: string, value: float, units: int, donated_value: float, purchased_value: float, deliveries: int}>
     */
    public function receivingBySupplier(ReportPeriod $period, ?int $limit = null): Collection
    {
        return InventoryBatches::query()
            ->join('stock_receipts', 'stock_receipts.id', '=', 'inventory_batches.stock_receipt_id')
            ->join('suppliers', 'suppliers.id', '=', 'stock_receipts.supplier_id')
            ->whereBetween('stock_receipts.received_date', $period->bounds())
            ->groupBy('suppliers.id', 'suppliers.name')
            ->selectRaw('suppliers.name as supplier, sum(inventory_batches.received_qty) as units, sum(inventory_batches.received_qty * inventory_batches.unit_cost) as value, sum(case when stock_receipts.is_donation then inventory_batches.received_qty * inventory_batches.unit_cost else 0 end) as donated_value, count(distinct stock_receipts.id) as deliveries')
            ->orderByDesc('value')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'supplier' => (string) $row->supplier,
                'value' => round((float) $row->value, 2),
                'units' => (int) $row->units,
                'donated_value' => round((float) $row->donated_value, 2),
                'purchased_value' => round((float) $row->value - (float) $row->donated_value, 2),
                'deliveries' => (int) $row->deliveries,
            ]);
    }

    /**
     * Value of usable stock currently held at each storage location.
     *
     * @return Collection<int, array{location: string, value: float, units: int}>
     */
    public function stockByLocation(?int $limit = null): Collection
    {
        return InventoryBatches::query()->usable()
            ->join('storage_locations', 'storage_locations.id', '=', 'inventory_batches.storage_location_id')
            ->groupBy('storage_locations.id', 'storage_locations.name')
            ->selectRaw('storage_locations.name as location, sum(remaining_qty) as units, sum(remaining_qty * unit_cost) as value')
            ->orderByDesc('value')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'location' => (string) $row->location,
                'value' => round((float) $row->value, 2),
                'units' => (int) $row->units,
            ]);
    }

    /**
     * Items with the most units issued in the period.
     *
     * @return Collection<int, array{item: string, units: int}>
     */
    public function topIssued(ReportPeriod $period, ?int $limit = null): Collection
    {
        return InventoryTransactions::query()
            ->join('inventory_items', 'inventory_items.id', '=', 'inventory_transactions.inventory_item_id')
            ->where('inventory_transactions.type', InventoryTransactionType::Issuance)
            ->whereBetween('inventory_transactions.created_at', $period->bounds())
            ->groupBy('inventory_items.id', 'inventory_items.name')
            ->selectRaw('inventory_items.name as item, -sum(inventory_transactions.quantity) as units')
            ->orderByDesc('units')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['item' => (string) $row->item, 'units' => (int) $row->units]);
    }

    /**
     * Adjustments recorded in the period, per type: count and net units.
     *
     * @return Collection<int, array{type: AdjustmentType, label: string, count: int, units: int}>
     */
    public function adjustmentsByType(ReportPeriod $period): Collection
    {
        $rows = InventoryAdjustments::query()
            ->whereBetween('created_at', $period->bounds())
            ->groupBy('type')
            ->selectRaw('type, count(*) as count, sum(changed_qty) as units')
            ->toBase()
            ->get()
            ->keyBy('type');

        return collect(AdjustmentType::cases())
            ->filter(fn (AdjustmentType $type): bool => (int) ($rows->get($type->value)->count ?? 0) > 0)
            ->map(fn (AdjustmentType $type): array => [
                'type' => $type,
                'label' => $type->label(),
                'count' => (int) $rows->get($type->value)->count,
                'units' => (int) ($rows->get($type->value)->units ?? 0),
            ])
            ->values();
    }

    /**
     * Requisitions submitted in the period, per status.
     *
     * @return Collection<int, array{status: RequisitionStatus, label: string, count: int}>
     */
    public function requisitionsByStatus(ReportPeriod $period): Collection
    {
        $counts = Requisitions::query()
            ->whereBetween('submitted_at', $period->bounds())
            ->groupBy('status')
            ->selectRaw('status, count(*) as count')
            ->pluck('count', 'status');

        return collect(RequisitionStatus::cases())
            ->filter(fn (RequisitionStatus $status): bool => (int) ($counts[$status->value] ?? 0) > 0)
            ->map(fn (RequisitionStatus $status): array => [
                'status' => $status,
                'label' => $status->label(),
                'count' => (int) $counts[$status->value],
            ])
            ->values();
    }

    /**
     * Batches with stock expiring within $days, soonest first.
     *
     * @return Collection<int, array{item: string, item_code: string, batch_number: string, lot_number: ?string, expiry_date: string, days_left: int, remaining_qty: int, unit: string, value: float}>
     */
    public function expiring(int $days = 30, ?int $limit = null): Collection
    {
        $today = CarbonImmutable::today();

        return InventoryBatches::query()
            ->expiringWithin($days)
            ->with('inventoryItem:id,name,item_code,unit')
            ->orderBy('expiration_date')
            ->orderBy('id')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->get()
            ->map(fn (InventoryBatches $batch): array => [
                'item' => (string) $batch->inventoryItem?->name,
                'item_code' => (string) $batch->inventoryItem?->item_code,
                'batch_number' => (string) $batch->batch_number,
                'lot_number' => $batch->lot_number,
                'expiry_date' => CarbonImmutable::parse($batch->expiration_date)->toDateString(),
                'days_left' => (int) $today->diffInDays(CarbonImmutable::parse($batch->expiration_date)->startOfDay()),
                'remaining_qty' => (int) $batch->remaining_qty,
                'unit' => (string) $batch->inventoryItem?->unit,
                'value' => round((float) $batch->remaining_qty * (float) $batch->unit_cost, 2),
            ]);
    }

    /**
     * Run one section. Snapshot sections ignore the period.
     */
    public function section(ReportSection $section, ReportPeriod $period, ?int $limit = null, int $expiringDays = 30): mixed
    {
        return match ($section) {
            ReportSection::Summary => $this->summary($period),
            ReportSection::Movement => $this->movement($period),
            ReportSection::StockHealth => $this->stockHealth(),
            ReportSection::ReorderItems => $this->reorderItems($limit),
            ReportSection::ReceivingBySupplier => $this->receivingBySupplier($period, $limit),
            ReportSection::StockByLocation => $this->stockByLocation($limit),
            ReportSection::TopIssued => $this->topIssued($period, $limit),
            ReportSection::AdjustmentsByType => $this->adjustmentsByType($period),
            ReportSection::RequisitionsByStatus => $this->requisitionsByStatus($period),
            ReportSection::Expiring => $this->expiring($expiringDays, $limit),
        };
    }
}

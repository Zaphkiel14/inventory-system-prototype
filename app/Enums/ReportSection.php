<?php

namespace App\Enums;

enum ReportSection: string
{
    case Summary = 'summary';
    case Movement = 'movement';
    case StockHealth = 'stock-health';
    case ReorderItems = 'reorder-items';
    case ReceivingBySupplier = 'receiving-by-supplier';
    case StockByLocation = 'stock-by-location';
    case TopIssued = 'top-issued';
    case AdjustmentsByType = 'adjustments-by-type';
    case RequisitionsByStatus = 'requisitions-by-status';
    case Expiring = 'expiring';

    public function label(): string
    {
        return match ($this) {
            self::Summary => 'Summary',
            self::Movement => 'Stock movement',
            self::StockHealth => 'Stock health',
            self::ReorderItems => 'Items to reorder',
            self::ReceivingBySupplier => 'Receiving by supplier',
            self::StockByLocation => 'Stock by location',
            self::TopIssued => 'Top issued items',
            self::AdjustmentsByType => 'Adjustments by type',
            self::RequisitionsByStatus => 'Requisitions by status',
            self::Expiring => 'Expiring batches',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Summary => 'Stock value, units received, issued and adjusted, and items needing attention.',
            self::Movement => 'Units received, issued and written down per day, week or month.',
            self::StockHealth => 'Active items by healthy, reorder, critical and out-of-stock status.',
            self::ReorderItems => 'Items at or below their reorder level, most urgent first.',
            self::ReceivingBySupplier => 'Value, units and deliveries received per supplier.',
            self::StockByLocation => 'Usable stock value and units per storage location.',
            self::TopIssued => 'Items with the most units issued.',
            self::AdjustmentsByType => 'Count and net units per adjustment type.',
            self::RequisitionsByStatus => 'Requisitions submitted, per status.',
            self::Expiring => 'Batches that expire soon, soonest first.',
        };
    }

    /**
     * Snapshot sections show current stock and ignore the date range.
     */
    public function isSnapshot(): bool
    {
        return match ($this) {
            self::StockHealth, self::ReorderItems, self::StockByLocation, self::Expiring => true,
            default => false,
        };
    }

    /**
     * Ranked lists that accept a row limit.
     */
    public function supportsLimit(): bool
    {
        return match ($this) {
            self::ReorderItems, self::ReceivingBySupplier, self::StockByLocation, self::TopIssued, self::Expiring => true,
            default => false,
        };
    }
}

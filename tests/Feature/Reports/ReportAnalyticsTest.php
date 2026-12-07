<?php

use App\Enums\AdjustmentType;
use App\Enums\InventoryTransactionType;
use App\Enums\ReportSection;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Services\Reports\ReportAnalytics;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonInterface;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    InventoryCategories::factory()->create();

    $this->supplier = Suppliers::factory()->create(['name' => 'Acme Supply']);
    $this->location = StorageLocations::factory()->create(['name' => 'Main Storage Room']);
    $this->item = InventoryItems::factory()->create([
        'name' => 'A4 Copy Paper',
        'minimum_stock' => 5,
        'reorder_level' => 20,
        'is_active' => true,
    ]);

    $this->analytics = new ReportAnalytics;
    $this->last30 = ReportPeriod::fromInput('30', null, null, null);
});

function stockIn(InventoryItems $item, int $qty, float $cost, CarbonInterface $at, array $overrides = []): InventoryBatches
{
    $receipt = StockReceipts::factory()->create([
        'supplier_id' => test()->supplier->id,
        'received_by' => test()->user->id,
        'received_date' => $at,
    ]);

    $batch = InventoryBatches::factory()->create([
        'inventory_item_id' => $item->id,
        'stock_receipt_id' => $receipt->id,
        'storage_location_id' => test()->location->id,
        'received_qty' => $qty,
        'remaining_qty' => $qty,
        'received_at' => $at,
        'unit_cost' => $cost,
        'expiration_date' => null,
        ...$overrides,
    ]);

    ledgerRow($batch, InventoryTransactionType::Receipt, $qty, $at);

    return $batch;
}

function ledgerRow(InventoryBatches $batch, InventoryTransactionType $type, int $qty, CarbonInterface $at): void
{
    $row = new InventoryTransactions([
        'inventory_item_id' => $batch->inventory_item_id,
        'batch_id' => $batch->id,
        'user_id' => test()->user->id,
        'type' => $type,
        'quantity' => $qty,
        'balance_after' => 0,
        'reference_type' => 'test',
        'reference_id' => 1,
    ]);
    $row->created_at = $at;
    $row->save();
}

test('the summary excludes ledger rows outside the period and compares to the previous one', function () {
    $batch = stockIn($this->item, 40, 10, now()->subDays(5));
    stockIn($this->item, 20, 10, now()->subDays(40));
    stockIn($this->item, 99, 10, now()->subDays(200));
    ledgerRow($batch, InventoryTransactionType::Issuance, -10, now()->subDays(2));

    $summary = $this->analytics->summary($this->last30);

    expect($summary['received'])->toBe(40)
        ->and($summary['received_delta'])->toBe(100.0)
        ->and($summary['issued'])->toBe(10)
        ->and($summary['issued_delta'])->toBeNull();
});

test('a period ending in the past only sees ledger rows inside it', function () {
    stockIn($this->item, 7, 1, now()->setDate(2026, 3, 10));
    stockIn($this->item, 50, 1, now()->setDate(2026, 4, 2));

    $march = ReportPeriod::fromInput('custom', '2026-03-01', '2026-03-31', null);

    expect($this->analytics->summary($march)['received'])->toBe(7)
        ->and($this->analytics->receivingBySupplier($march)->first())->toMatchArray(['supplier' => 'Acme Supply', 'units' => 7]);
});

test('movement keeps empty buckets and counts rows on the boundary days', function () {
    stockIn($this->item, 12, 1, now()->subDays(29)->startOfDay());
    stockIn($this->item, 3, 1, now()->endOfDay());
    stockIn($this->item, 100, 1, now()->subDays(30)->endOfDay());

    $movement = collect($this->analytics->movement($this->last30));

    expect($movement)->toHaveCount(30)
        ->and($movement->sum('received'))->toBe(15)
        ->and($movement->firstWhere('date', '2026-12-06')['received'])->toBe(3)
        ->and($movement->firstWhere('date', '2026-11-07')['received'])->toBe(12);
});

test('top issued honours the period and a null limit returns every row', function () {
    foreach (range(1, 10) as $number) {
        $item = InventoryItems::factory()->create(['name' => "Item {$number}", 'is_active' => true]);
        $batch = stockIn($item, 100, 1, now()->subDays(20));
        ledgerRow($batch, InventoryTransactionType::Issuance, -$number, now()->subDays(3));
    }

    $outside = stockIn($this->item, 100, 1, now()->subDays(60));
    ledgerRow($outside, InventoryTransactionType::Issuance, -90, now()->subDays(45));

    $all = $this->analytics->topIssued($this->last30);
    $top3 = $this->analytics->topIssued($this->last30, 3);

    expect($all)->toHaveCount(10)
        ->and($all->first())->toBe(['item' => 'Item 10', 'units' => 10])
        ->and($all->pluck('item'))->not->toContain('A4 Copy Paper')
        ->and($top3->pluck('item')->all())->toBe(['Item 10', 'Item 9', 'Item 8']);
});

test('ranked lists apply the limit', function () {
    foreach (range(1, 4) as $number) {
        $supplier = Suppliers::factory()->create(['name' => "Supplier {$number}"]);
        $location = StorageLocations::factory()->create(['name' => "Room {$number}"]);
        $receipt = StockReceipts::factory()->create(['supplier_id' => $supplier->id, 'received_by' => $this->user->id, 'received_date' => now()->subDay()]);
        InventoryBatches::factory()->create([
            'inventory_item_id' => $this->item->id,
            'stock_receipt_id' => $receipt->id,
            'storage_location_id' => $location->id,
            'received_qty' => $number,
            'remaining_qty' => $number,
            'unit_cost' => 10,
            'expiration_date' => null,
        ]);
    }

    expect($this->analytics->receivingBySupplier($this->last30))->toHaveCount(4)
        ->and($this->analytics->receivingBySupplier($this->last30, 2)->pluck('supplier')->all())->toBe(['Supplier 4', 'Supplier 3'])
        ->and($this->analytics->stockByLocation())->toHaveCount(4)
        ->and($this->analytics->stockByLocation(1)->pluck('location')->all())->toBe(['Room 4']);
});

test('receiving by supplier splits donated from purchased value', function () {
    $donation = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id, 'received_by' => $this->user->id, 'received_date' => now()->subDays(2), 'is_donation' => true]);
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id, 'stock_receipt_id' => $donation->id, 'storage_location_id' => $this->location->id,
        'received_qty' => 10, 'remaining_qty' => 10, 'unit_cost' => 5, 'expiration_date' => null,
    ]);
    $purchase = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id, 'received_by' => $this->user->id, 'received_date' => now()->subDays(3), 'is_donation' => false]);
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id, 'stock_receipt_id' => $purchase->id, 'storage_location_id' => $this->location->id,
        'received_qty' => 4, 'remaining_qty' => 4, 'unit_cost' => 10, 'expiration_date' => null,
    ]);

    expect($this->analytics->receivingBySupplier($this->last30)->first())->toMatchArray([
        'supplier' => 'Acme Supply',
        'units' => 14,
        'value' => 90.0,
        'donated_value' => 50.0,
        'purchased_value' => 40.0,
        'deliveries' => 2,
    ]);
});

test('stock health and reorder items are snapshots of usable stock', function () {
    stockIn($this->item, 3, 1, now()->subDays(3));

    $reorder = InventoryItems::factory()->create(['minimum_stock' => 5, 'reorder_level' => 20, 'is_active' => true]);
    stockIn($reorder, 15, 1, now()->subDays(3));

    $out = InventoryItems::factory()->create(['minimum_stock' => 5, 'reorder_level' => 20, 'is_active' => true]);

    expect($this->analytics->stockHealth())->toBe(['out' => 1, 'critical' => 1, 'reorder' => 1, 'healthy' => 0])
        ->and($this->analytics->reorderItems()->pluck('id')->all())->toBe([$out->id, $this->item->id, $reorder->id])
        ->and($this->analytics->reorderItems(1)->pluck('id')->all())->toBe([$out->id]);
});

test('adjustments by type only count the period', function () {
    $batch = stockIn($this->item, 50, 1, now()->subDays(10));

    $record = function (AdjustmentType $type, int $change, CarbonInterface $at) use ($batch): void {
        $adjustment = InventoryAdjustments::create([
            'batch_id' => $batch->id,
            'user_id' => $this->user->id,
            'type' => $type,
            'requested_by' => 'A',
            'approved_by' => 'B',
            'previous_qty' => 50,
            'changed_qty' => $change,
            'new_qty' => 50 + $change,
            'reason' => 'Test',
        ]);
        InventoryAdjustments::withoutEvents(fn () => InventoryAdjustments::whereKey($adjustment->id)->toBase()->update(['created_at' => $at]));
    };

    $record(AdjustmentType::Damage, -3, now()->subDays(5));
    $record(AdjustmentType::Damage, -2, now()->subDays(4));
    $record(AdjustmentType::Return, 1, now()->subDays(3));
    $record(AdjustmentType::Loss, -9, now()->subDays(90));

    $rows = $this->analytics->adjustmentsByType($this->last30)->keyBy(fn (array $row) => $row['type']->value);

    expect($rows->keys()->sort()->values()->all())->toBe(['damage', 'return'])
        ->and($rows['damage']['count'])->toBe(2)
        ->and($rows['damage']['units'])->toBe(-5)
        ->and($rows['return']['units'])->toBe(1);
});

test('requisitions by status count requests submitted in the period', function () {
    Requisitions::factory()->pending()->count(2)->create(['submitted_at' => now()->subDays(3)]);
    Requisitions::factory()->approved()->create(['submitted_at' => now()->subDays(4)]);
    Requisitions::factory()->pending()->create(['submitted_at' => now()->subDays(100)]);

    $rows = $this->analytics->requisitionsByStatus($this->last30)->keyBy(fn (array $row) => $row['status']->value);

    expect($rows->keys()->sort()->values()->all())->toBe(['approved', 'pending'])
        ->and($rows['pending']['count'])->toBe(2)
        ->and($rows['approved']['count'])->toBe(1);
});

test('expiring lists only usable batches expiring in the window, soonest first', function () {
    $later = stockIn($this->item, 5, 2, now()->subDays(10), ['expiration_date' => today()->addDays(20)]);
    $sooner = stockIn($this->item, 4, 3, now()->subDays(10), ['expiration_date' => today()->addDays(2)]);
    $today = stockIn($this->item, 1, 1, now()->subDays(10), ['expiration_date' => today()]);
    stockIn($this->item, 9, 1, now()->subDays(10), ['expiration_date' => today()->subDay()]);                      // already expired
    stockIn($this->item, 9, 1, now()->subDays(10), ['expiration_date' => today()->addDays(60)]);                   // outside window
    stockIn($this->item, 9, 1, now()->subDays(10), ['expiration_date' => today()->addDay(), 'remaining_qty' => 0]); // no stock
    stockIn($this->item, 9, 1, now()->subDays(10));                                                                 // never expires

    $rows = $this->analytics->expiring();

    expect($rows->pluck('batch_number')->all())->toBe([$today->batch_number, $sooner->batch_number, $later->batch_number])
        ->and($rows->first())->toMatchArray(['item' => 'A4 Copy Paper', 'expiry_date' => today()->toDateString(), 'days_left' => 0])
        ->and($rows[1])->toMatchArray(['days_left' => 2, 'remaining_qty' => 4, 'value' => 12.0])
        ->and($this->analytics->expiring(30, 2))->toHaveCount(2)
        ->and($this->analytics->expiring(90))->toHaveCount(4);
});

test('the section method dispatches each section and snapshots ignore the period', function () {
    stockIn($this->item, 25, 2, now()->subDays(5), ['expiration_date' => today()->addDays(5)]);

    $lastWeek = ReportPeriod::fromInput('30', null, null, null);
    $ancient = ReportPeriod::fromInput('custom', '2020-01-01', '2020-01-31', null);

    foreach (ReportSection::cases() as $section) {
        $result = $this->analytics->section($section, $lastWeek);

        expect($result)->not->toBeNull();

        if ($section->isSnapshot()) {
            expect($this->analytics->section($section, $ancient))->toEqual($result);
        }
    }

    expect($this->analytics->section(ReportSection::Summary, $lastWeek))->toBe($this->analytics->summary($lastWeek))
        ->and($this->analytics->section(ReportSection::Expiring, $lastWeek, null, 3))->toHaveCount(0)
        ->and($this->analytics->section(ReportSection::Expiring, $lastWeek, null, 10))->toHaveCount(1);
});

test('only the four snapshot sections are flagged as snapshots', function () {
    $snapshots = collect(ReportSection::cases())->filter->isSnapshot()->map->value->sort()->values()->all();

    expect(ReportSection::cases())->toHaveCount(10)
        ->and($snapshots)->toBe(['expiring', 'reorder-items', 'stock-by-location', 'stock-health']);
});

<?php

namespace Database\Seeders;

use App\Enums\InventoryTransactionType;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Services\Inventory\BatchCodeGenerator;
use App\Services\Property\PropertyClassifier;
use App\Support\IntegrationSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Property items (is_property) for the RIS, ICS and PAR: three per class
 * (SPLV, SPHV, PPE), each stocked through two complete deliveries with unit
 * costs that sit clearly inside its class under the PropertySettings
 * thresholds. Batches and "receipt" ledger rows are written the same way as
 * InventoryBatchesSeeder.
 *
 * Runs after the other stock seeders, so InventoryBatchesSeeder never draws
 * these items into its random deliveries (which would give them costs from
 * the wrong class).
 */
class PropertyItemsSeeder extends Seeder
{
    /**
     * Item code, name, unit, useful life (years), expected class, and the unit
     * cost and quantity of each of its two deliveries.
     *
     * @var list<array{code: string, name: string, unit: string, life: int, class: string, deliveries: list<array{cost: string, qty: int}>}>
     */
    public const ITEMS = [
        ['code' => 'PRP-0001', 'name' => 'Ergonomic Office Chair', 'unit' => 'Piece', 'life' => 3, 'class' => 'splv', 'deliveries' => [['cost' => '3250.00', 'qty' => 12], ['cost' => '3380.00', 'qty' => 8]]],
        ['code' => 'PRP-0002', 'name' => 'Stand Electric Fan 16"', 'unit' => 'Unit', 'life' => 3, 'class' => 'splv', 'deliveries' => [['cost' => '1950.00', 'qty' => 10], ['cost' => '2075.00', 'qty' => 6]]],
        ['code' => 'PRP-0003', 'name' => 'Digital Blood Pressure Monitor', 'unit' => 'Unit', 'life' => 3, 'class' => 'splv', 'deliveries' => [['cost' => '2800.00', 'qty' => 10], ['cost' => '2850.00', 'qty' => 6]]],
        ['code' => 'PRP-0004', 'name' => 'Laptop Computer 14"', 'unit' => 'Unit', 'life' => 5, 'class' => 'sphv', 'deliveries' => [['cost' => '42500.00', 'qty' => 4], ['cost' => '43900.00', 'qty' => 4]]],
        ['code' => 'PRP-0005', 'name' => 'Laser Printer, Monochrome', 'unit' => 'Unit', 'life' => 5, 'class' => 'sphv', 'deliveries' => [['cost' => '18900.00', 'qty' => 3], ['cost' => '19450.00', 'qty' => 3]]],
        ['code' => 'PRP-0006', 'name' => 'Desktop Computer Set', 'unit' => 'Set', 'life' => 5, 'class' => 'sphv', 'deliveries' => [['cost' => '38750.00', 'qty' => 4], ['cost' => '39500.00', 'qty' => 2]]],
        ['code' => 'PRP-0007', 'name' => 'Split-type Air Conditioner 2.0 HP', 'unit' => 'Unit', 'life' => 10, 'class' => 'ppe', 'deliveries' => [['cost' => '68500.00', 'qty' => 2], ['cost' => '69900.00', 'qty' => 2]]],
        ['code' => 'PRP-0008', 'name' => 'Portable Ultrasound Machine', 'unit' => 'Unit', 'life' => 10, 'class' => 'ppe', 'deliveries' => [['cost' => '385000.00', 'qty' => 1], ['cost' => '392000.00', 'qty' => 1]]],
        ['code' => 'PRP-0009', 'name' => 'Diesel Generator Set 10 kVA', 'unit' => 'Set', 'life' => 10, 'class' => 'ppe', 'deliveries' => [['cost' => '245000.00', 'qty' => 1], ['cost' => '251500.00', 'qty' => 1]]],
    ];

    /** Days ago the first and the second delivery of every item arrived. */
    private const DELIVERY_DAYS_AGO = [75, 40];

    public function run(BatchCodeGenerator $codes, PropertyClassifier $classifier): void
    {
        $supplierIds = Suppliers::where('is_active', true)->pluck('id');
        $users = User::pluck('id');
        $locations = StorageLocations::pluck('id');

        if ($supplierIds->isEmpty() || $users->isEmpty() || $locations->isEmpty()) {
            $this->command?->warn('No active suppliers, users or storage locations; skipping property items.');

            return;
        }

        $items = [];

        foreach (self::ITEMS as $spec) {
            $items[] = [$spec, InventoryItems::factory()->property($spec['life'])->create([
                'item_code' => $spec['code'],
                'name' => $spec['name'],
                'unit' => $spec['unit'],
                'requires_expiry' => false,
                'minimum_stock' => 1,
                'reorder_level' => 2,
                'is_active' => true,
            ])];
        }

        // Laptops, desktops, computers and printers are the ICT items PMSS reads.
        $ictCategoryId = IntegrationSettings::ictCategoryId();

        foreach ($items as [, $item]) {
            if ($ictCategoryId !== null && $item->is_property && preg_match('/laptop|desktop|computer|printer/i', $item->name) === 1) {
                $item->inventoryCategory()->syncWithoutDetaching([$ictCategoryId]);
            }
        }

        foreach (self::DELIVERY_DAYS_AGO as $delivery => $daysAgo) {
            $receivedAt = Carbon::now()->subDays($daysAgo)->setTime(10, 0);

            $receipt = StockReceipts::factory()
                ->complete()
                ->receivedOn($receivedAt)
                ->state([
                    'supplier_id' => $supplierIds->random(),
                    'received_by' => $users->random(),
                    'purchase_order_number' => 'PO-'.$receivedAt->format('Y').'-8'.$delivery.'001',
                    'remarks' => 'Equipment and furniture delivery, checked against the delivery receipt.',
                ])
                ->create();

            foreach ($items as [$spec, $item]) {
                ['cost' => $cost, 'qty' => $qty] = $spec['deliveries'][$delivery];

                if ($classifier->classify($item, $cost)->value !== $spec['class']) {
                    throw new LogicException("{$spec['name']} at {$cost} is not {$spec['class']} under the current property thresholds.");
                }

                $batch = InventoryBatches::factory()->create([
                    'inventory_item_id' => $item->id,
                    'stock_receipt_id' => $receipt->id,
                    'storage_location_id' => $locations->random(),
                    'batch_number' => $codes->generate('batch_number', $receivedAt),
                    'lot_number' => $codes->generate('lot_number', $receivedAt),
                    'received_qty' => $qty,
                    'remaining_qty' => $qty,
                    'received_at' => $receivedAt,
                    'unit_cost' => $cost,
                    'manufactured_date' => null,
                    'expiration_date' => null,
                ]);

                $this->ledger($batch, $receipt, $receivedAt);
            }
        }
    }

    /**
     * The "receipt" ledger row for a new batch, as InventoryBatchesSeeder writes it.
     */
    protected function ledger(InventoryBatches $batch, StockReceipts $receipt, Carbon $at): void
    {
        $transaction = new InventoryTransactions([
            'inventory_item_id' => $batch->inventory_item_id,
            'batch_id' => $batch->id,
            'user_id' => $receipt->received_by,
            'type' => InventoryTransactionType::Receipt,
            'quantity' => $batch->received_qty,
            'balance_after' => InventoryBatches::where('inventory_item_id', $batch->inventory_item_id)->sum('remaining_qty'),
            'reference_type' => StockReceipts::class,
            'reference_id' => $receipt->id,
        ]);

        $transaction->created_at = $at;
        $transaction->updated_at = $at;
        $transaction->save();
    }
}

<?php

use App\Enums\AdjustmentType;
use App\Enums\AuditAction;
use App\Enums\InventoryTransactionType;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Enums\PropertyTagStatus;
use App\Enums\ReceiptStatus;
use App\Enums\RegistrationRequestStatus;
use App\Enums\RequisitionStatus;
use App\Livewire\Configurations\StickerProfiles;
use App\Livewire\Inventory\Adjustments;
use App\Livewire\Inventory\Items;
use App\Livewire\Inventory\Receiving;
use App\Livewire\Inventory\Stocks;
use App\Livewire\Monitoring\AuditLogs as AuditLogsPage;
use App\Livewire\Monitoring\ExpirationMonitoring;
use App\Livewire\Monitoring\StockMonitoring;
use App\Livewire\Monitoring\StockReconciliation;
use App\Livewire\Monitoring\TransactionHistory;
use App\Livewire\PropertyManagement\InventoryCustodianSlips;
use App\Livewire\PropertyManagement\PropertyRegister;
use App\Livewire\PropertyManagement\PropertyTagQueue;
use App\Livewire\PropertyManagement\RegistrationRequests;
use App\Livewire\Requisitions\RequisitionList;
use App\Livewire\Users\UserList;
use App\Models\AuditLogs;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\PropertyRegistrationRequests;
use App\Models\PropertyTags;
use App\Models\Requisitions;
use App\Models\StickerSheetProfiles;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Support\IntegrationSettings;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Column sorting on the main lists (App\Livewire\Concerns\SortsTable). Every page
 * is seeded with three records, "a", "b" and "c", whose columns order differently,
 * so an order proves which column was used.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Asia/Manila'));
    fakeAreaHierarchy();

    $this->user = User::factory()->create(['name' => 'Jane Clerk']);
    $this->actingAs($this->user);
    IntegrationSettings::setRegistrationRequestsVisible(true);

    InventoryCategories::factory()->create(['is_active' => true]);
});

/** @param array<string, mixed> $attributes */
function sortItem(string $name, array $attributes = []): InventoryItems
{
    return InventoryItems::factory()->create([
        'name' => $name,
        'minimum_stock' => 5,
        'reorder_level' => 20,
        'is_active' => true,
        'requires_expiry' => false,
        ...$attributes,
    ]);
}

/** @param array<string, mixed> $attributes */
function sortBatch(InventoryItems $item, int $qty, array $attributes = []): InventoryBatches
{
    return InventoryBatches::factory()->create([
        'inventory_item_id' => $item->id,
        'received_qty' => $qty,
        'remaining_qty' => $qty,
        'unit_cost' => 2,
        'expiration_date' => null,
        ...$attributes,
    ]);
}

function sortLedger(InventoryBatches $batch, InventoryTransactionType $type, int $qty, CarbonInterface $at, ?User $by = null): InventoryTransactions
{
    $row = new InventoryTransactions([
        'inventory_item_id' => $batch->inventory_item_id,
        'batch_id' => $batch->id,
        'user_id' => ($by ?? test()->user)->id,
        'type' => $type,
        'quantity' => $qty,
        'balance_after' => max(0, $qty),
        'reference_type' => 'test',
        'reference_id' => 1,
    ]);
    $row->created_at = $at;
    $row->save();

    return $row;
}

/**
 * The seeded page: its component, how to reach its rows, its records' ids by
 * letter, the expected ascending order of each column and the default order.
 * An order is letters; "(ac)" is a tie that may come in either order.
 *
 * @return array{component: class-string, rows: string, key: string, set: array<string, mixed>, ids: array<string, int>, orders: array<string, string>, default: string}
 */
function sortPage(string $page): array
{
    $day = fn (int $ago) => now()->subDays($ago);
    $user = fn (string $name) => User::factory()->create(['name' => $name]);

    switch ($page) {
        case 'requisitions':
            $make = fn (string $number, string $name, RequisitionStatus $status, int $ago) => Requisitions::factory()
                ->create(['request_number' => $number, 'requester_name' => $name, 'status' => $status, 'submitted_at' => $day($ago)])->id;

            return [
                'component' => RequisitionList::class, 'rows' => 'requests', 'key' => 'id', 'set' => ['status' => 'all'],
                'ids' => [
                    'a' => $make('REQ-2', 'Alice', RequisitionStatus::Pending, 1),
                    'b' => $make('REQ-3', 'Carl', RequisitionStatus::Approved, 2),
                    'c' => $make('REQ-1', 'Bea', RequisitionStatus::Issued, 3),
                ],
                'orders' => ['request_number' => 'cab', 'requester_name' => 'acb', 'status' => 'abc', 'submitted_at' => 'cba'],
                'default' => 'abc',
            ];

        case 'receiving':
            $make = fn (string $ref, string $supplier, string $po, int $ago, string $by, ReceiptStatus $status) => StockReceipts::factory()->create([
                'reference_number' => $ref,
                'supplier_id' => Suppliers::factory()->create(['name' => $supplier])->id,
                'purchase_order_number' => $po,
                'received_date' => $day($ago),
                'received_by' => $user($by)->id,
                'status' => $status,
            ])->id;

            return [
                'component' => Receiving::class, 'rows' => 'receipts', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make('DR-2', 'Cebu Supply', 'PO-1', 3, 'Ben', ReceiptStatus::Partial),
                    'b' => $make('DR-3', 'Abra Supply', 'PO-2', 1, 'Cora', ReceiptStatus::Closed),
                    'c' => $make('DR-1', 'Bicol Supply', 'PO-3', 2, 'Ana', ReceiptStatus::Complete),
                ],
                'orders' => ['reference' => 'cab', 'supplier' => 'bca', 'po_number' => 'abc', 'received_date' => 'acb', 'received_by' => 'cab', 'status' => 'abc'],
                'default' => 'bca',
            ];

        case 'adjustments':
            $make = fn (int $ago, AdjustmentType $type, string $item, string $requested, string $approved) => InventoryAdjustments::factory()->create([
                'batch_id' => sortBatch(sortItem($item), 50)->id,
                'user_id' => test()->user->id,
                'type' => $type,
                'requested_by' => $requested,
                'approved_by' => $approved,
                'created_at' => $day($ago),
            ])->id;

            return [
                'component' => Adjustments::class, 'rows' => 'adjustments', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make(1, AdjustmentType::Return, 'Apron', 'Bo', 'Yna'),
                    'b' => $make(3, AdjustmentType::Damage, 'Cotton', 'Cy', 'Xia'),
                    'c' => $make(2, AdjustmentType::Loss, 'Bandage', 'Al', 'Zoe'),
                ],
                'orders' => ['created_at' => 'bca', 'type' => 'bca', 'item' => 'acb', 'requested_by' => 'cab', 'approved_by' => 'bac'],
                'default' => 'acb',
            ];

        case 'stock monitoring':
            $make = function (string $name, int $qty, int $issued, int $expiresIn) {
                $batch = sortBatch(sortItem($name), $qty, ['expiration_date' => today()->addDays($expiresIn)]);
                sortLedger($batch, InventoryTransactionType::Issuance, -$issued, now()->subDay());

                return $batch->inventory_item_id;
            };

            return [
                'component' => StockMonitoring::class, 'rows' => 'items', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make('Cotton', 100, 300, 30),
                    'b' => $make('Apron', 15, 30, 10),
                    'c' => $make('Bandage', 3, 1, 20),
                ],
                'orders' => ['name' => 'bca', 'status' => 'cba', 'available' => 'cba', 'cover_days' => 'abc', 'next_expiry' => 'bca'],
                'default' => 'cba',
            ];

        case 'expiration monitoring':
            $make = fn (string $item, string $number, string $location, int $qty, int $cost, int $expiresIn) => sortBatch(sortItem($item), $qty, [
                'batch_number' => $number,
                'storage_location_id' => StorageLocations::factory()->create(['name' => $location])->id,
                'unit_cost' => $cost,
                'expiration_date' => today()->addDays($expiresIn),
            ])->id;

            return [
                'component' => ExpirationMonitoring::class, 'rows' => 'batches', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make('Cotton', 'BAT-2', 'Annex', 10, 9, 3),
                    'b' => $make('Apron', 'BAT-3', 'Cold Room', 30, 1, 2),
                    'c' => $make('Bandage', 'BAT-1', 'Basement', 20, 3, 1),
                ],
                'orders' => ['item' => 'bca', 'batch_number' => 'cab', 'location' => 'acb', 'remaining_qty' => 'acb', 'value' => 'bca', 'expiration_date' => 'cba'],
                'default' => 'cba',
            ];

        case 'transaction history':
            $make = fn (int $ago, InventoryTransactionType $type, string $item, string $by) => sortLedger(sortBatch(sortItem($item), 9), $type, 1, $day($ago), $user($by))->id;

            return [
                'component' => TransactionHistory::class, 'rows' => 'transactions', 'key' => 'id', 'set' => ['range' => 'all'],
                'ids' => [
                    'a' => $make(1, InventoryTransactionType::Receipt, 'Cotton', 'Ben'),
                    'b' => $make(3, InventoryTransactionType::Adjustment, 'Apron', 'Cora'),
                    'c' => $make(2, InventoryTransactionType::Issuance, 'Bandage', 'Ana'),
                ],
                'orders' => ['created_at' => 'bca', 'type' => 'acb', 'item' => 'bca', 'user' => 'cab'],
                'default' => 'acb',
            ];

        case 'audit logs':
            AuditLogs::query()->toBase()->delete();

            $make = function (int $ago, string $by, AuditAction $action) use ($day, $user) {
                $log = new AuditLogs([
                    'user_id' => $user($by)->id,
                    'action' => $action,
                    'auditable_type' => (new Requisitions)->getMorphClass(),
                    'auditable_id' => '999',
                    'old_values' => [],
                    'new_values' => [],
                    'subject_type' => AuditLogs::SUBJECT_REQUISITION,
                    'subject_label' => 'RIS 999',
                ]);
                $log->created_at = $day($ago);
                $log->save();

                return $log->id;
            };

            return [
                'component' => AuditLogsPage::class, 'rows' => 'logs', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make(1, 'Ben', AuditAction::Deleted),
                    'b' => $make(3, 'Cora', AuditAction::Created),
                    'c' => $make(2, 'Ana', AuditAction::Updated),
                ],
                'orders' => ['created_at' => 'bca', 'user' => 'cab', 'action' => 'bca'],
                'default' => 'acb',
            ];

        case 'stock reconciliation':
            $over = sortBatch(sortItem('Cotton'), 5);
            $short = sortBatch(sortItem('Apron'), 5);
            sortLedger($short, InventoryTransactionType::Receipt, 5, now()->subDay());
            $short->update(['remaining_qty' => 0]);
            $even = sortBatch(sortItem('Bandage'), 5);
            sortLedger($even, InventoryTransactionType::Receipt, 5, now()->subDay());

            return [
                'component' => StockReconciliation::class, 'rows' => 'pagedRows', 'key' => 'item_id', 'set' => [],
                'ids' => ['a' => $over->inventory_item_id, 'b' => $short->inventory_item_id, 'c' => $even->inventory_item_id],
                'orders' => ['item' => 'bca', 'variance' => 'bca', 'status' => 'bac'],
                'default' => 'bca',
            ];

        case 'tag queue':
            $make = function (string $number, string $item, string $to, PropertyTagStatus $status, int $printedAgo, int $documentAgo) use ($day) {
                $document = PropertyDocuments::factory()->create(['to_name' => $to, 'document_date' => $day($documentAgo)->toDateString(), 'status' => PropertyDocumentStatus::Active]);
                $line = PropertyDocumentLines::factory()->create(['property_document_id' => $document->id, 'property_number' => $number, 'item_name' => $item]);

                return PropertyTags::factory()->create(['property_document_line_id' => $line->id, 'status' => $status, 'last_printed_at' => $day($printedAgo)])->id;
            };

            return [
                'component' => PropertyTagQueue::class, 'rows' => 'tags', 'key' => 'id', 'set' => ['status' => ''],
                'ids' => [
                    'a' => $make('PN-2', 'Cabinet', 'Ben', PropertyTagStatus::Printed, 1, 1),
                    'b' => $make('PN-3', 'Armchair', 'Cora', PropertyTagStatus::Pending, 3, 3),
                    'c' => $make('PN-1', 'Bench', 'Ana', PropertyTagStatus::Printed, 2, 2),
                ],
                'orders' => ['property_number' => 'cab', 'item_name' => 'bca', 'to_name' => 'cab', 'status' => 'b(ac)', 'last_printed' => 'bca'],
                'default' => 'bca',
            ];

        case 'registration requests':
            $make = fn (int $ago, string $description, string $number, string $custodian, RegistrationRequestStatus $status) => PropertyRegistrationRequests::factory()->create([
                'description' => $description,
                'property_number_claimed' => $number,
                'custodian_name' => $custodian,
                'status' => $status,
                'created_at' => $day($ago),
            ])->id;

            return [
                'component' => RegistrationRequests::class, 'rows' => 'requests', 'key' => 'id', 'set' => ['status' => ''],
                'ids' => [
                    'a' => $make(1, 'Laptop', 'PN-3', 'Ben', RegistrationRequestStatus::Rejected),
                    'b' => $make(3, 'Desktop', 'PN-1', 'Cora', RegistrationRequestStatus::Accepted),
                    'c' => $make(2, 'Printer', 'PN-2', 'Ana', RegistrationRequestStatus::Pending),
                ],
                'orders' => ['created_at' => 'bca', 'description' => 'bac', 'property_number' => 'bca', 'custodian' => 'cab', 'status' => 'cba'],
                'default' => 'acb',
            ];

        case 'items':
            $make = fn (string $code, string $name) => sortItem($name, ['item_code' => $code])->id;

            return [
                'component' => Items::class, 'rows' => 'items', 'key' => 'id', 'set' => [],
                'ids' => ['a' => $make('INV-2', 'Apron'), 'b' => $make('INV-3', 'Bandage'), 'c' => $make('INV-1', 'Cotton')],
                'orders' => ['item_code' => 'cab'],
                'default' => 'abc',
            ];

        case 'property register':
            $make = function (PropertyDocumentStatus $status, int $ago) use ($day) {
                $document = PropertyDocuments::factory()->create(['status' => $status, 'finalized_at' => now(), 'document_date' => $day($ago)->toDateString()]);

                return PropertyDocumentLines::factory()->create(['property_document_id' => $document->id])->id;
            };

            return [
                'component' => PropertyRegister::class, 'rows' => 'lines', 'key' => 'id', 'set' => ['status' => ''],
                'ids' => [
                    'a' => $make(PropertyDocumentStatus::Returned, 1),
                    'b' => $make(PropertyDocumentStatus::Active, 2),
                    'c' => $make(PropertyDocumentStatus::Disposed, 3),
                ],
                'orders' => ['status' => 'bac'],
                'default' => 'abc',
            ];

        case 'stocks':
            $make = fn (string $item, string $batch, int $remaining, int $expiresIn, string $location, int $ago, string $po, string $reference, string $lot) => sortBatch(sortItem($item), 30, [
                'batch_number' => $batch,
                'lot_number' => $lot,
                'remaining_qty' => $remaining,
                'expiration_date' => today()->addDays($expiresIn),
                'storage_location_id' => StorageLocations::factory()->create(['name' => $location])->id,
                'received_at' => $day($ago),
                'stock_receipt_id' => StockReceipts::factory()->create(['purchase_order_number' => $po, 'reference_number' => $reference])->id,
            ])->id;

            return [
                'component' => Stocks::class, 'rows' => 'batches', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make('Cotton', 'BAT-2', 10, 100, 'Cold Room', 1, 'PO-3', 'DR-2', 'LOT-1'),
                    'b' => $make('Apron', 'BAT-3', 0, 50, 'Annex', 3, 'PO-2', 'DR-1', 'LOT-3'),
                    'c' => $make('Bandage', 'BAT-1', 20, -1, 'Basement', 2, 'PO-1', 'DR-3', 'LOT-2'),
                ],
                'orders' => [
                    'item' => 'bca', 'batch_number' => 'cab', 'remaining' => 'bac', 'expiry' => 'cba', 'location' => 'bca', 'status' => 'cab',
                    'received_at' => 'bca', 'purchase_order_number' => 'cba', 'reference_number' => 'bac', 'lot_number' => 'acb',
                ],
                'default' => 'acb',
            ];

        case 'custodian slips':
            $make = fn (string $number, string $to, int $renewal, PropertyDocumentStatus $status, PropertyClass $class, int $ago) => PropertyDocuments::factory()->create([
                'type' => PropertyDocumentType::Ics,
                'ics_class' => $class,
                'document_number' => $number,
                'to_name' => $to,
                'renewal_due_on' => today()->addDays($renewal),
                'status' => $status,
                'document_date' => $day($ago)->toDateString(),
            ])->id;

            return [
                'component' => InventoryCustodianSlips::class, 'rows' => 'documents', 'key' => 'id', 'set' => [],
                'ids' => [
                    'a' => $make('N-2', 'Cora', 10, PropertyDocumentStatus::Returned, PropertyClass::Sphv, 1),
                    'b' => $make('N-3', 'Ana', 30, PropertyDocumentStatus::Draft, PropertyClass::Splv, 3),
                    'c' => $make('N-1', 'Ben', 20, PropertyDocumentStatus::Active, PropertyClass::Splv, 2),
                ],
                'orders' => ['document_number' => 'cab', 'classification' => '(bc)a', 'document_date' => 'bca', 'to_name' => 'bca', 'renewal_due_on' => 'acb', 'status' => 'bca'],
                'default' => 'acb',
            ];
    }

    throw new InvalidArgumentException("Unknown page: {$page}");
}

/** @param array{component: class-string, set: array<string, mixed>} $fixture */
function sortLivewire(array $fixture): Testable
{
    $page = Livewire::withoutLazyLoading()->test($fixture['component']);

    foreach ($fixture['set'] as $property => $value) {
        $page->set($property, $value);
    }

    return $page;
}

/** The listed records as letters, in order. */
function sortedLetters(Testable $page, array $fixture): string
{
    $rows = $page->instance()->{$fixture['rows']};
    $rows = $rows instanceof LengthAwarePaginator ? collect($rows->items()) : collect($rows);
    $letters = array_flip($fixture['ids']);

    return $rows->map(fn ($row) => $letters[data_get($row, $fixture['key'])] ?? '?')->implode('');
}

/** Asserts an order such as "b(ac)", reversed for descending. */
function expectOrder(string $actual, string $expected, string $direction, string $context): void
{
    preg_match_all('/\(([a-z]+)\)|([a-z])/', $expected, $matches, PREG_SET_ORDER);
    $groups = array_map(fn (array $m): string => ($m[1] ?? '') !== '' ? $m[1] : $m[2], $matches);

    if ($direction === 'desc') {
        $groups = array_reverse($groups);
    }

    $sorted = fn (string $letters): string => collect(str_split($letters))->sort()->implode('');
    $offset = 0;
    $seen = [];

    foreach ($groups as $group) {
        $seen[] = $sorted(substr($actual, $offset, strlen($group)) ?: '-');
        $offset += strlen($group);
    }

    expect($seen)->toBe(array_map($sorted, $groups), "{$context} {$direction}: got {$actual}")
        ->and(strlen($actual))->toBe($offset, "{$context} {$direction}: duplicated or missing rows in {$actual}");
}

dataset('sortable pages', [
    'requisitions', 'receiving', 'adjustments', 'stock monitoring', 'expiration monitoring', 'transaction history',
    'audit logs', 'stock reconciliation', 'tag queue', 'registration requests', 'items', 'property register', 'stocks', 'custodian slips',
]);

test('every column sorts both ways, and the same column again flips the direction', function (string $page) {
    $fixture = sortPage($page);
    $component = sortLivewire($fixture);

    foreach ($fixture['orders'] as $column => $expected) {
        $component->call('sort', $column)->assertSet('sortBy', $column);

        // A page that opens on this column already (Items by name) starts flipped.
        $first = $component->get('sortDirection');
        expectOrder(sortedLetters($component, $fixture), $expected, $first, $column);

        $component->call('sort', $column)->assertSet('sortDirection', $first === 'asc' ? 'desc' : 'asc');
        expectOrder(sortedLetters($component, $fixture), $expected, $component->get('sortDirection'), $column);
    }
})->with('sortable pages');

test('the default order is unchanged, and sorting by nothing restores it', function (string $page) {
    $fixture = sortPage($page);
    $component = sortLivewire($fixture);

    expect(sortedLetters($component, $fixture))->toBe($fixture['default']);

    $column = array_key_first($fixture['orders']);
    $component->call('sort', $column)->call('sort', $column)->call('sort', '');

    expect(sortedLetters($component, $fixture))->toBe($fixture['default']);
})->with('sortable pages');

test('sorting goes back to the first page', function (string $page) {
    $fixture = sortPage($page);

    sortLivewire($fixture)
        ->call('setPage', 2)
        ->call('sort', array_key_first($fixture['orders']))
        ->assertSet('paginators.page', 1);
})->with('sortable pages');

test('an unknown column is ignored by sort()', function (string $page) {
    $fixture = sortPage($page);
    $component = sortLivewire($fixture);
    $before = [$component->get('sortBy'), $component->get('sortDirection')];

    $component->call('sort', 'password')->assertOk();

    expect([$component->get('sortBy'), $component->get('sortDirection')])->toBe($before)
        ->and(sortedLetters($component, $fixture))->toBe($fixture['default']);
})->with('sortable pages');

test('a tampered sort column set by the client never reaches the query', function (string $page) {
    $fixture = sortPage($page);

    $component = sortLivewire($fixture)->set('sortBy', 'id; drop table users')->assertOk();

    expect(sortedLetters($component, $fixture))->toBe($fixture['default']);
})->with('sortable pages');

test('a tampered sort direction set by the client never reaches the query', function (string $page) {
    $fixture = sortPage($page);

    $component = sortLivewire($fixture)->set('sortDirection', 'asc; drop table users')->assertOk();

    // Falls back to a real direction of the default column, with every row still listed.
    expect(sortedLetters($component, $fixture))->toBeIn([$fixture['default'], strrev($fixture['default'])]);
})->with('sortable pages');

test('a tampered sort in the page address falls back safely', function (string $page) {
    $fixture = sortPage($page);

    $component = Livewire::withoutLazyLoading()
        ->withQueryParams(['sortBy' => 'id; drop table users', 'sortDirection' => 'sideways', ...$fixture['set']])
        ->test($fixture['component'])
        ->assertOk();

    foreach ($fixture['set'] as $property => $value) {
        $component->set($property, $value);
    }

    expect(sortedLetters($component, $fixture))->toBe($fixture['default']);
})->with('sortable pages');

test('clearing the filters restores the default order on the monitoring pages', function (string $page) {
    $fixture = sortPage($page);
    $component = sortLivewire($fixture)->call('sort', array_key_first($fixture['orders']))->call('clearFilters');

    foreach ($fixture['set'] as $property => $value) {
        $component->set($property, $value);
    }

    $component->assertSet('sortBy', '');
    expect(sortedLetters($component, $fixture))->toBe($fixture['default']);
})->with(['stock monitoring', 'expiration monitoring', 'transaction history', 'audit logs', 'stock reconciliation']);

test('the requisition work queues stay oldest first', function (string $status) {
    $newer = Requisitions::factory()->create(['status' => RequisitionStatus::Pending, 'submitted_at' => now()->subDay()]);
    $older = Requisitions::factory()->create(['status' => RequisitionStatus::Pending, 'submitted_at' => now()->subDays(3)]);

    $page = Livewire::withoutLazyLoading()->test(RequisitionList::class)->set('status', $status);

    expect(collect($page->instance()->requests->items())->pluck('id')->all())->toBe([$older->id, $newer->id]);
})->with(['action', 'pending']);

test('sticker profiles list the default first, and sort by name either way', function () {
    $default = StickerSheetProfiles::default();
    $default->update(['name' => 'Middle sheet']);
    $late = StickerSheetProfiles::factory()->create(['name' => 'Zulu sheet']);
    $early = StickerSheetProfiles::factory()->create(['name' => 'Alpha sheet']);

    $page = Livewire::withoutLazyLoading()->test(StickerProfiles::class);
    $ids = fn () => $page->instance()->profiles->pluck('id')->all();

    expect($ids())->toBe([$default->id, $early->id, $late->id]);

    $page->call('sort', 'name');
    expect($ids())->toBe([$early->id, $default->id, $late->id]);

    $page->call('sort', 'name');
    expect($ids())->toBe([$late->id, $default->id, $early->id]);

    $page->call('sort', '')->set('sortBy', 'columns; drop table users');
    expect($ids())->toBe([$default->id, $early->id, $late->id]);
});

test('items without a cover estimate or an expiry date stay last in both directions', function (string $column) {
    $none = sortItem('Aardvark Folder');
    sortBatch($none, 1);

    $dated = [];
    foreach (['Bandage' => [30, 10], 'Cotton' => [60, 40]] as $name => [$issued, $expiresIn]) {
        $batch = sortBatch(sortItem($name), 30, ['expiration_date' => today()->addDays($expiresIn)]);
        sortLedger($batch, InventoryTransactionType::Issuance, -$issued, now()->subDay());
        $dated[] = $batch->inventory_item_id;
    }

    $page = Livewire::withoutLazyLoading()->test(StockMonitoring::class)->call('sort', $column);
    $last = fn () => collect($page->instance()->items->items())->last()->id;

    expect($last())->toBe($none->id);
    $page->call('sort', $column);
    expect($last())->toBe($none->id)
        ->and($page->instance()->items->total())->toBe(3);
})->with(['cover_days', 'next_expiry']);

test('ledger exceptions sort by each of their columns', function (string $column, string $field) {
    foreach (['Cotton' => 3, 'Apron' => 1, 'Bandage' => 2] as $name => $ago) {
        // Stock with no receipt entry behind it is an exception.
        sortBatch(sortItem($name), 5, ['received_at' => now()->subDays($ago)]);
    }

    $page = Livewire::withoutLazyLoading()->test(StockReconciliation::class);
    $rows = fn () => collect($page->instance()->pagedExceptions->items());
    $default = $rows()->all();

    $page->call('sortExceptions', $column)->assertSet('exceptionSortBy', $column)->assertSet('exceptionSortDirection', 'asc');
    $ascending = $rows();
    $page->call('sortExceptions', $column)->assertSet('exceptionSortDirection', 'desc');
    $descending = $rows();

    expect($default)->not->toBeEmpty()
        ->and($ascending->pluck($field)->all())->toEqual($ascending->pluck($field)->sort()->values()->all())
        ->and($descending->pluck($field)->all())->toEqual($descending->pluck($field)->sortDesc()->values()->all())
        ->and($descending)->toHaveCount(count($default));

    $page->call('sortExceptions', '')->assertSet('exceptionSortBy', '');
    expect($rows()->all())->toEqual($default);

    $page->set('exceptionSortBy', 'item; drop table users')->set('exceptionSortDirection', 'sideways')->assertOk();
    expect($rows()->all())->toEqual($default);
})->with([
    'issue' => ['issue', 'kind'],
    'item' => ['item', 'item_name'],
    'date' => ['date', 'occurred_at'],
]);

test('the user list still refuses to sort for someone who is no longer an admin', function () {
    $this->user->forceFill(['is_admin' => true])->save();
    $page = Livewire::withoutLazyLoading()->test(UserList::class);

    $this->user->forceFill(['is_admin' => false])->save();

    $page->call('sort', 'email')->assertForbidden();
});

test('the phone sort control offers each column and states the direction', function (string $page) {
    $fixture = sortPage($page);
    $component = sortLivewire($fixture);

    // Stocks shows the phone control in its table layout only; cards have their own toolbar.
    if ($page === 'stocks') {
        $component->set('layout', 'table');
    }

    $component->assertSee('Sort by');

    foreach ($component->instance()->sortOptions() as $key => $label) {
        $component->assertSeeHtml('value="'.$key.'"')->assertSee($label);
    }

    $component->call('sort', array_key_last($fixture['orders']));

    $component->assertSee($component->get('sortDirection') === 'asc'
        ? 'Ascending order. Switch to descending'
        : 'Descending order. Switch to ascending');
})->with('sortable pages');

test('clearing the reconciliation filters also restores the order of the ledger exceptions', function () {
    Livewire::withoutLazyLoading()->test(StockReconciliation::class)
        ->call('sortExceptions', 'item')
        ->call('clearFilters')
        ->assertSet('exceptionSortBy', '')
        ->assertSet('exceptionSortDirection', 'asc');
});

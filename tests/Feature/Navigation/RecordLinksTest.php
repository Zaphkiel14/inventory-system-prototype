<?php

use App\Enums\AdjustmentType;
use App\Enums\AuditAction;
use App\Enums\InventoryTransactionType;
use App\Enums\PropertyDocumentType;
use App\Livewire\Inventory\Adjustments;
use App\Livewire\Inventory\Items;
use App\Livewire\Inventory\Receiving;
use App\Livewire\Inventory\Stocks;
use App\Livewire\Inventory\Suppliers as SupplierList;
use App\Livewire\Monitoring\AuditLogs;
use App\Livewire\Monitoring\TransactionHistory;
use App\Livewire\PropertyManagement\InventoryCustodianSlips;
use App\Livewire\PropertyManagement\PropertyAcknowledgmentReceipts;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\AuditLogs as AuditLog;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\StockReceipts;
use App\Models\Suppliers;
use App\Models\User;
use App\Services\Inventory\TransactionReferences;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    $this->actingAs(User::factory()->create());
    InventoryCategories::factory()->create();

    $this->supplier = Suppliers::factory()->create(['name' => 'Acme Supply']);
    $this->receipt = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id, 'reference_number' => 'DR-LINK-1']);
    $this->item = InventoryItems::factory()->create(['name' => 'Linked Gauze', 'requires_expiry' => false, 'is_active' => true]);
    $this->batch = InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id,
        'stock_receipt_id' => $this->receipt->id,
        'batch_number' => 'BAT-LINK-1',
        'received_qty' => 50,
        'remaining_qty' => 50,
    ]);
});

/** Opens a page the way following the URL would: with that URL's query. */
function followLink(string $url, string $component): Testable
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return Livewire::withoutLazyLoading()->withQueryParams($query)->test($component);
}

function linkedAdjustment(): InventoryAdjustments
{
    return InventoryAdjustments::create([
        'batch_id' => test()->batch->id,
        'user_id' => auth()->id(),
        'type' => AdjustmentType::Damage,
        'requested_by' => 'Ana Requester',
        'approved_by' => 'Mark Supervisor',
        'previous_qty' => 50,
        'changed_qty' => -5,
        'new_qty' => 45,
        'reason' => 'Water damage',
    ]);
}

function ledgerEntry(string $referenceType, int $referenceId): InventoryTransactions
{
    return new InventoryTransactions(['reference_type' => $referenceType, 'reference_id' => $referenceId]);
}

test('each ledger reference links to a page that opens that record', function () {
    $requisition = Requisitions::factory()->approved()->withLine($this->item, 2)->create();
    $issuance = StockIssuances::factory()->create(['requisition_id' => $requisition->id]);
    $adjustment = linkedAdjustment();

    $references = app(TransactionReferences::class)->resolve(collect([
        ledgerEntry(StockReceipts::class, $this->receipt->id),
        ledgerEntry(StockIssuances::class, $issuance->id),
        ledgerEntry(InventoryAdjustments::class, $adjustment->id),
    ]));

    followLink($references[StockReceipts::class.':'.$this->receipt->id]['url'], Receiving::class)
        ->assertSet('viewingId', $this->receipt->id)
        ->assertSet('open', '')
        ->assertDispatched('modal-show', name: 'view-receipt');

    followLink($references[StockIssuances::class.':'.$issuance->id]['url'], RequisitionList::class)
        ->assertSet('openId', $requisition->id)
        ->assertDispatched('modal-show', name: 'request-detail');

    followLink($references[InventoryAdjustments::class.':'.$adjustment->id]['url'], Adjustments::class)
        ->assertSet('viewingId', $adjustment->id)
        ->assertSee('Water damage')
        ->assertDispatched('modal-show', name: 'view-adjustment');
});

test('an open id opens that record on the item, supplier and property document pages', function () {
    followLink(route('inventory.items', ['open' => $this->item->id]), Items::class)
        ->assertSet('viewingId', $this->item->id)
        ->assertDispatched('modal-show', name: 'view-item');

    followLink(route('inventory.suppliers', ['open' => $this->supplier->id]), SupplierList::class)
        ->assertDispatched('edit-supplier', id: $this->supplier->id);

    $ics = PropertyDocuments::factory()->ics()->create();
    $par = PropertyDocuments::factory()->par()->create();

    followLink(route('property-management.ics', ['open' => $ics->id]), InventoryCustodianSlips::class)
        ->assertDispatched('edit-property-document', id: $ics->id);
    followLink(route('property-management.par', ['open' => $par->id]), PropertyAcknowledgmentReceipts::class)
        ->assertDispatched('edit-property-document', id: $par->id);
});

test('a property list does not open a document of the other type', function () {
    $par = PropertyDocuments::factory()->par()->create();

    followLink(route('property-management.ics', ['open' => $par->id]), InventoryCustodianSlips::class)
        ->assertNotDispatched('edit-property-document')
        ->assertDispatched('toast-show');
});

test('an unknown or junk open id shows a toast and opens nothing', function (string $component, mixed $open) {
    Livewire::withoutLazyLoading()
        ->withQueryParams(['open' => $open])
        ->test($component)
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSet('open', '')
        ->assertDispatched('toast-show')
        ->assertNotDispatched('modal-show')
        ->assertNotDispatched('edit-supplier')
        ->assertNotDispatched('edit-property-document');
})->with([
    'items' => [Items::class],
    'receiving' => [Receiving::class],
    'adjustments' => [Adjustments::class],
    'suppliers' => [SupplierList::class],
    'ics' => [InventoryCustodianSlips::class],
    'par' => [PropertyAcknowledgmentReceipts::class],
])->with([
    'unknown' => ['999999'],
    'text' => ['abc'],
    'negative' => ['-1'],
    'zero' => ['0'],
    'overflow' => ['99999999999999999999999'],
    'array' => [['1']],
]);

test('the item filter limits stocks and the ledger to that item', function () {
    $other = InventoryBatches::factory()->create(['batch_number' => 'BAT-OTHER-1']);

    foreach ([$this->batch, $other] as $batch) {
        InventoryTransactions::create([
            'inventory_item_id' => $batch->inventory_item_id,
            'batch_id' => $batch->id,
            'user_id' => auth()->id(),
            'type' => InventoryTransactionType::Receipt,
            'quantity' => 1,
            'balance_after' => 1,
            'reference_type' => StockReceipts::class,
            'reference_id' => $batch->stock_receipt_id,
        ]);
    }

    followLink(route('inventory.stocks', ['item' => $this->item->id]), Stocks::class)
        ->assertSee('BAT-LINK-1')
        ->assertDontSee('BAT-OTHER-1')
        ->call('clearItem')
        ->assertSee('BAT-OTHER-1');

    $history = followLink(route('monitoring.transaction-history', ['item' => $this->item->id, 'range' => 'all']), TransactionHistory::class);
    expect($history->instance()->transactions->pluck('inventory_item_id')->unique()->all())->toBe([$this->item->id]);

    $history->call('clearItem');
    expect($history->instance()->transactions->total())->toBe(2);
});

test('the supplier filter limits receiving to that supplier', function () {
    StockReceipts::factory()->create(['reference_number' => 'DR-OTHER-9']);

    followLink(route('inventory.receiving', ['supplier' => $this->supplier->id]), Receiving::class)
        ->assertSee('DR-LINK-1')
        ->assertDontSee('DR-OTHER-9')
        ->assertSee('Acme Supply')
        ->call('clearSupplier')
        ->assertSee('DR-OTHER-9');
});

test('a junk item or supplier filter is ignored', function (string $component, string $property, mixed $value) {
    Livewire::withoutLazyLoading()
        ->withQueryParams([$property => $value])
        ->test($component)
        ->assertOk()
        ->assertSet($property, null)
        ->assertSee($component === Receiving::class ? 'DR-LINK-1' : 'Linked Gauze');
})->with([
    'stocks item' => [Stocks::class, 'item'],
    'receiving supplier' => [Receiving::class, 'supplier'],
])->with([
    'text' => ['abc'],
    'sql' => ['1 OR 1=1'],
    'negative' => ['-5'],
    'array' => [['1']],
]);

test('the audit subject shows one record history and nothing else', function () {
    $mine = Requisitions::factory()->pending()->create();
    $other = Requisitions::factory()->pending()->create();
    $document = PropertyDocuments::factory()->ics()->create();

    foreach ([$mine, $other] as $requisition) {
        AuditLog::record(AuditAction::StatusChanged, $requisition, ['status' => 'pending'], ['status' => 'cancelled']);
    }
    $document->update(['fund_cluster' => '05']);

    $page = followLink(route('monitoring.audit-logs', ['subject' => 'requisition:'.$mine->id]), AuditLogs::class);
    $logs = $page->instance()->logs;

    expect($logs->total())->toBeGreaterThan(0)
        ->and(collect($logs->items())->pluck('auditable_id')->map(fn ($id) => (int) $id)->unique()->all())->toBe([$mine->id]);

    $documentLogs = followLink(route('monitoring.audit-logs', ['subject' => 'ics:'.$document->id]), AuditLogs::class)->instance()->logs;
    expect($documentLogs->total())->toBeGreaterThan(0)
        ->and(collect($documentLogs->items())->pluck('subject_type')->unique()->all())->toBe(['ics']);
});

test('a junk audit subject is ignored', function (mixed $subject) {
    Livewire::withQueryParams(['subject' => $subject])
        ->test(AuditLogs::class)
        ->assertOk()
        ->assertSet('subject', '');
})->with([
    'unknown type' => ['user:1'],
    'no id' => ['ics:'],
    'zero' => ['par:0'],
    'injection' => ['requisition:1 OR 1=1'],
    'array' => [['ics:1']],
]);

test('the request window links to its issuances, documents and audit history', function () {
    $requisition = Requisitions::factory()->approved()->withLine($this->item, 4)->create();
    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->call('release')
        ->assertHasNoErrors();
    $issuance = StockIssuances::sole();
    $document = PropertyDocuments::factory()->ics()->create(['requisition_id' => $requisition->id]);
    $unrelated = PropertyDocuments::factory()->par()->create();

    $page = Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id);

    expect($page->instance()->propertyDocuments->modelKeys())->toBe([$document->id])
        ->and($unrelated->type)->toBe(PropertyDocumentType::Par);

    $html = $page->html();
    expect($html)
        ->toContain($issuance->issuance_number)
        ->toContain(e(route('monitoring.transaction-history', ['search' => $issuance->issuance_number, 'range' => 'all'])))
        ->toContain(e(route('property-management.ics', ['open' => $document->id])))
        ->not->toContain(e(route('property-management.par', ['open' => $unrelated->id])))
        ->toContain(e(route('monitoring.audit-logs', ['subject' => 'requisition:'.$requisition->id])));

    $ledger = followLink(route('monitoring.transaction-history', ['search' => $issuance->issuance_number, 'range' => 'all']), TransactionHistory::class);
    expect($ledger->instance()->transactions->total())->toBe(1);
});

test('ledger tables and record windows render their links', function () {
    Livewire::withoutLazyLoading()->test(Stocks::class)
        ->assertSeeHtml(e(route('inventory.items', ['open' => $this->item->id])))
        ->assertSeeHtml(e(route('inventory.receiving', ['open' => $this->receipt->id])));

    Livewire::withoutLazyLoading()->test(SupplierList::class)
        ->assertSeeHtml(e(route('inventory.receiving', ['supplier' => $this->supplier->id])));

    Livewire::withoutLazyLoading()->test(Items::class)
        ->call('view', $this->item->id)
        ->assertSeeHtml(e(route('inventory.stocks', ['item' => $this->item->id])))
        ->assertSeeHtml(e(route('monitoring.transaction-history', ['item' => $this->item->id, 'range' => 'all'])));

    InventoryTransactions::create([
        'inventory_item_id' => $this->item->id,
        'batch_id' => $this->batch->id,
        'user_id' => auth()->id(),
        'type' => InventoryTransactionType::Receipt,
        'quantity' => 50,
        'balance_after' => 50,
        'reference_type' => StockReceipts::class,
        'reference_id' => $this->receipt->id,
    ]);

    Livewire::withoutLazyLoading()->test(TransactionHistory::class)
        ->assertSeeHtml(e(route('inventory.receiving', ['open' => $this->receipt->id])));
});

test('the adjustment window can be opened and closed from the list', function () {
    $adjustment = linkedAdjustment();

    Livewire::withoutLazyLoading()->test(Adjustments::class)
        ->call('view', $adjustment->id)
        ->assertSet('viewingId', $adjustment->id)
        ->assertDispatched('modal-show', name: 'view-adjustment')
        ->assertSee('Water damage')
        ->call('closeView')
        ->assertSet('viewingId', null);
});

test('clearing the audit subject brings the other records back', function () {
    [$mine, $other] = Requisitions::factory()->count(2)->pending()->create();

    foreach ([$mine, $other] as $requisition) {
        AuditLog::record(AuditAction::StatusChanged, $requisition, ['status' => 'pending'], ['status' => 'cancelled']);
    }

    $page = followLink(route('monitoring.audit-logs', ['subject' => 'requisition:'.$mine->id]), AuditLogs::class);
    $filtered = $page->instance()->logs->total();

    $page->call('clearSubject')->assertSet('subject', '');

    expect($page->instance()->logs->total())->toBeGreaterThan($filtered);
});

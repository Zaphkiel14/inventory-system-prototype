<?php

use App\Enums\ReceiptStatus;
use App\Livewire\Inventory\Receiving;
use App\Livewire\Inventory\ReceivingCreateForm;
use App\Livewire\Inventory\Stocks;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    $this->supplier = Suppliers::factory()->create();
    $this->location = StorageLocations::factory()->create();
    $this->item = InventoryItems::factory()->create(['requires_expiry' => false, 'is_active' => true]);
});

function receivingForm(): Testable
{
    return Livewire::test(ReceivingCreateForm::class)
        ->set('form.supplier_id', test()->supplier->id)
        ->set('form.reference_number', 'DR-TIME-001')
        ->set('form.purchase_order_number', 'PO-TIME-001')
        ->set('form.items.0.inventory_item_id', test()->item->id)
        ->set('form.items.0.storage_location_id', test()->location->id)
        ->set('form.items.0.quantity', 10)
        ->set('form.items.0.unit_cost', 5)
        ->set('attachments', [UploadedFile::fake()->create('dr.pdf', 50, 'application/pdf')]);
}

it('defaults the received and delivery dates to the current date and time', function () {
    $this->travelTo(now()->setDate(2026, 11, 24)->setTime(14, 35));

    Livewire::test(ReceivingCreateForm::class)
        ->assertSet('form.received_date', '2026-11-24T14:35')
        ->assertSet('form.delivery_date', '2026-11-24T14:35');
});

it('requires a delivery date', function () {
    receivingForm()
        ->set('form.delivery_date', '')
        ->call('save')
        ->assertHasErrors(['form.delivery_date' => 'required']);

    expect(StockReceipts::count())->toBe(0);
});

it('stores the received and delivery dates with their times', function () {
    receivingForm()
        ->set('form.delivery_date', '2026-11-23T08:45')
        ->set('form.received_date', '2026-11-23T10:15')
        ->call('save')
        ->assertHasNoErrors();

    $receipt = StockReceipts::sole();

    expect($receipt->delivery_date->format('Y-m-d H:i'))->toBe('2026-11-23 08:45')
        ->and($receipt->received_date->format('Y-m-d H:i'))->toBe('2026-11-23 10:15');

    $this->get(route('inventory.receiving'))->assertOk()->assertSee('Loading receipts');

    Livewire::withoutLazyLoading()->test(Receiving::class)->assertSee('10:15 AM');
});

it('requires a received date', function () {
    receivingForm()
        ->set('form.received_date', '')
        ->call('save')
        ->assertHasErrors(['form.received_date' => 'required']);
});

it('links each receipt to its stock batches on the inventory stock page', function () {
    $receipt = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id, 'reference_number' => 'DR-LINK-001']);
    InventoryBatches::factory()->count(2)->create(['stock_receipt_id' => $receipt->id, 'inventory_item_id' => $this->item->id, 'storage_location_id' => $this->location->id]);

    $this->get(route('inventory.receiving'))->assertOk();

    Livewire::withoutLazyLoading()->test(Receiving::class)
        ->assertSee(route('inventory.stocks', ['receipt' => $receipt->id]), false)
        ->assertSee('View stock batches (2)');
});

it('filters the inventory stock page to one receipt and can clear it', function () {
    $mine = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id, 'reference_number' => 'DR-1']);
    $other = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id, 'reference_number' => 'DR-10']);

    $shown = InventoryBatches::factory()->create(['stock_receipt_id' => $mine->id, 'inventory_item_id' => $this->item->id, 'storage_location_id' => $this->location->id]);
    $hidden = InventoryBatches::factory()->create(['stock_receipt_id' => $other->id, 'inventory_item_id' => $this->item->id, 'storage_location_id' => $this->location->id]);

    $page = Livewire::withoutLazyLoading()->withQueryParams(['receipt' => $mine->id])->test(Stocks::class)
        ->assertSet('receipt', $mine->id)
        ->assertSee('Showing batches from receipt')
        ->assertSee($shown->batch_number)
        ->assertDontSee($hidden->batch_number);

    $page->call('clearReceipt')
        ->assertSet('receipt', null)
        ->assertSee($shown->batch_number)
        ->assertSee($hidden->batch_number);

    Livewire::withoutLazyLoading()->withQueryParams(['receipt' => $mine->id])->test(Stocks::class)
        ->call('clearFilters')
        ->assertSet('receipt', null);
});

it('logs the signed-in user as the receiver and shows them in the receiving table', function () {
    $clerk = User::factory()->create(['name' => 'Rita Storekeeper']);
    $this->actingAs($clerk);

    receivingForm()->call('save')->assertHasNoErrors();

    expect((int) StockReceipts::sole()->received_by)->toBe($clerk->id);

    $this->get(route('inventory.receiving'))->assertOk();

    Livewire::withoutLazyLoading()->test(Receiving::class)
        ->assertSee('Received By')
        ->assertSee('Rita Storekeeper');
});

it('views a receipt with its batches and attachments in a modal', function () {
    Storage::fake('public');

    $clerk = User::factory()->create(['name' => 'Rita Storekeeper']);
    $receipt = StockReceipts::factory()->create([
        'supplier_id' => $this->supplier->id,
        'received_by' => $clerk->id,
        'reference_number' => 'DR-VIEW-001',
        'purchase_order_number' => 'PO-777',
        'remarks' => 'Two cartons dented on arrival.',
    ]);
    InventoryBatches::factory()->create([
        'stock_receipt_id' => $receipt->id, 'inventory_item_id' => $this->item->id, 'storage_location_id' => $this->location->id,
        'batch_number' => 'BAT-VIEW-1', 'received_qty' => 12, 'remaining_qty' => 12, 'unit_cost' => 2.5,
    ]);

    $photo = UploadedFile::fake()->image('delivery.jpg')->store('stock-receipts', 'public');
    $invoice = UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf')->store('stock-receipts', 'public');
    $receipt->attachments()->create(['path' => $photo]);
    $receipt->attachments()->create(['path' => $invoice]);
    $receipt->attachments()->create(['path' => 'stock-receipts/gone.pdf']);

    $page = Livewire::withoutLazyLoading()->test(Receiving::class)
        ->assertSee('View details')
        ->call('view', $receipt->id)
        ->assertSet('viewingId', $receipt->id)
        ->assertDispatched('modal-show', name: 'view-receipt')
        ->assertSee('DR-VIEW-001')
        ->assertSee('PO-777')
        ->assertSee('Rita Storekeeper')
        ->assertSee('Two cartons dented on arrival.')
        ->assertSee('BAT-VIEW-1')
        ->assertSee('30.00') // total cost: 12 x 2.50
        ->assertSee('Attachments')
        ->assertSee(basename($photo))
        ->assertSee(basename($invoice))
        ->assertSee('File is missing from storage')
        ->assertSeeHtml(Storage::disk('public')->url($photo));

    $groups = $page->instance()->viewingAttachments;

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['receipt_id'])->toBe($receipt->id)
        ->and($groups[0]['is_current'])->toBeTrue();

    $files = collect($groups[0]['files'])->keyBy('name');

    expect($files[basename($photo)]['image'])->toBeTrue()
        ->and($files[basename($invoice)]['pdf'])->toBeTrue()
        ->and($files['gone.pdf']['url'])->toBeNull();
});

it('says so when a receipt has no attachments', function () {
    $receipt = StockReceipts::factory()->create(['supplier_id' => $this->supplier->id]);

    Livewire::withoutLazyLoading()->test(Receiving::class)
        ->call('view', $receipt->id)
        ->assertSee('No files were attached to this receipt.');
});

/**
 * Receipt rows for the test item with blank codes, except where $typed gives a
 * batch number for a row index.
 *
 * @param  array<int, string>  $typed  row index => typed batch number
 * @return list<array<string, mixed>>
 */
function receiptRows(int $count, array $typed = []): array
{
    return collect(range(0, $count - 1))->map(fn (int $index) => [
        'inventory_item_id' => test()->item->id,
        'storage_location_id' => test()->location->id,
        'batch_number' => $typed[$index] ?? '',
        'lot_number' => '',
        'ordered_qty' => '',
        'quantity' => 5,
        'unit_cost' => 5,
        'manufactured_date' => null,
        'expiration_date' => null,
    ])->all();
}

/** @return list<string> */
function receivedCodes(string $column): array
{
    return InventoryBatches::query()->orderBy('id')->pluck($column)->all();
}

/** @return list<string> */
function codeSequence(string $prefix, array $numbers): array
{
    return array_map(fn (int $number) => sprintf('%s-20260615-%05d', $prefix, $number), $numbers);
}

it('numbers the batches and lots of a ten-row receipt consecutively', function () {
    $this->travelTo(now()->setDate(2026, 6, 15)->setTime(10, 0));

    receivingForm()->set('form.items', receiptRows(10))->call('save')->assertHasNoErrors();

    expect(receivedCodes('batch_number'))->toBe(codeSequence('BAT', range(1, 10)))
        ->and(receivedCodes('lot_number'))->toBe(codeSequence('LOT', range(1, 10)));
});

it('does not repeat a typed batch number that matches the generated pattern', function () {
    $this->travelTo(now()->setDate(2026, 6, 15)->setTime(10, 0));

    receivingForm()
        ->set('form.items', receiptRows(10, [4 => 'BAT-20260615-00006']))
        ->call('save')
        ->assertHasNoErrors();

    expect(receivedCodes('batch_number'))->toBe(codeSequence('BAT', [1, 2, 3, 4, 6, 7, 8, 9, 10, 11]))
        ->and(receivedCodes('lot_number'))->toBe(codeSequence('LOT', range(1, 10)));
});

it('continues the sequence across separate receipts, including codes added in between', function () {
    $this->travelTo(now()->setDate(2026, 6, 15)->setTime(10, 0));

    receivingForm()->set('form.items', receiptRows(2))->call('save')->assertHasNoErrors();

    // Another process (a second worker) takes the next number in between.
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id,
        'batch_number' => 'BAT-20260615-00003',
        'lot_number' => 'LOT-20260615-00003',
    ]);

    receivingForm()
        ->set('form.reference_number', 'DR-TIME-002')
        ->set('form.items', receiptRows(2))
        ->call('save')
        ->assertHasNoErrors();

    expect(receivedCodes('batch_number'))->toBe(codeSequence('BAT', [1, 2, 3, 4, 5]))
        ->and(receivedCodes('lot_number'))->toBe(codeSequence('LOT', [1, 2, 3, 4, 5]));
});

describe('purchase order number', function () {
    it('is required on a purchase', function () {
        receivingForm()
            ->set('receiptType', 'purchase')
            ->set('form.purchase_order_number', '')
            ->call('save')
            ->assertHasErrors(['form.purchase_order_number' => 'required']);

        expect(StockReceipts::count())->toBe(0)
            ->and(InventoryBatches::count())->toBe(0);
    });

    it('is optional on a donation and stored as null', function () {
        receivingForm()
            ->set('receiptType', 'donation')
            ->set('form.purchase_order_number', '')
            ->call('save')
            ->assertHasNoErrors();

        $receipt = StockReceipts::sole();

        expect($receipt->is_donation)->toBeTrue()
            ->and($receipt->purchase_order_number)->toBeNull();
    });

    it('clears its error when the receipt is switched to a donation', function () {
        receivingForm()
            ->set('form.purchase_order_number', '')
            ->call('save')
            ->assertHasErrors(['form.purchase_order_number'])
            ->set('receiptType', 'donation')
            ->assertHasNoErrors(['form.purchase_order_number']);
    });

    it('is required again when a donation is switched back to a purchase', function () {
        receivingForm()
            ->set('form.purchase_order_number', '')
            ->set('receiptType', 'donation')
            ->set('receiptType', 'purchase')
            ->call('save')
            ->assertHasErrors(['form.purchase_order_number' => 'required']);

        expect(StockReceipts::count())->toBe(0);
    });

    it('keeps a PO of "0" instead of storing null', function () {
        receivingForm()
            ->set('form.purchase_order_number', '0')
            ->call('save')
            ->assertHasNoErrors();

        expect(StockReceipts::sole()->purchase_order_number)->toBe('0');
    });

    it('takes a follow-up PO from the root, ignoring what the request sends', function (string $sent) {
        $root = StockReceipts::factory()->partial()->create([
            'supplier_id' => $this->supplier->id,
            'purchase_order_number' => 'PO-ROOT-001',
        ]);
        $root->lines()->create(['inventory_item_id' => $this->item->id, 'ordered_qty' => 10]);

        Livewire::test(ReceivingCreateForm::class)
            ->call('followUp', $root->id)
            ->set('form.purchase_order_number', $sent)
            ->set('form.reference_number', 'DR-FOLLOW-002')
            ->set('form.items.0.storage_location_id', $this->location->id)
            ->set('form.items.0.unit_cost', 5)
            ->call('save')
            ->assertHasNoErrors();

        expect(StockReceipts::query()->where('parent_receipt_id', $root->id)->sole()->purchase_order_number)
            ->toBe('PO-ROOT-001');
    })->with([
        'a different PO' => 'PO-OTHER-999',
        'a blank PO' => '',
    ]);

    it('is not required on a follow-up of a purchase that never had one', function () {
        $root = StockReceipts::factory()->partial()->create([
            'supplier_id' => $this->supplier->id,
            'purchase_order_number' => null,
        ]);
        $root->lines()->create(['inventory_item_id' => $this->item->id, 'ordered_qty' => 10]);

        Livewire::test(ReceivingCreateForm::class)
            ->call('followUp', $root->id)
            ->assertSet('receiptType', 'purchase')
            ->assertSet('form.purchase_order_number', '')
            ->set('form.reference_number', 'DR-FOLLOW-001')
            ->set('form.items.0.storage_location_id', $this->location->id)
            ->set('form.items.0.unit_cost', 5)
            ->call('save')
            ->assertHasNoErrors();

        $child = StockReceipts::query()->where('parent_receipt_id', $root->id)->sole();

        expect($child->purchase_order_number)->toBeNull()
            ->and($child->status)->toBe(ReceiptStatus::Complete)
            ->and(InventoryBatches::sole()->received_qty)->toBe(10);
    });
});

describe('line row uids', function () {
    it('gives every line a unique uid that survives removing a middle line', function () {
        $component = Livewire::test(ReceivingCreateForm::class)->call('addItem')->call('addItem');
        $uids = collect($component->get('form.items'))->pluck('uid');

        expect($uids)->toHaveCount(3)
            ->and($uids->every(fn ($uid) => is_string($uid) && Str::isUuid($uid)))->toBeTrue()
            ->and($uids->unique())->toHaveCount(3);

        $component->call('removeItem', 1);

        expect(collect($component->get('form.items'))->pluck('uid')->all())->toBe([$uids[0], $uids[2]]);
    });

    it('backfills a unique uid on lines set without one', function () {
        $component = Livewire::test(ReceivingCreateForm::class)
            ->set('form.items', [
                ['inventory_item_id' => '', 'quantity' => ''],
                ['inventory_item_id' => '', 'quantity' => ''],
            ]);

        $uids = collect($component->get('form.items'))->pluck('uid');

        expect($uids)->toHaveCount(2)
            ->and($uids->every(fn ($uid) => is_string($uid) && Str::isUuid($uid)))->toBeTrue()
            ->and($uids->unique())->toHaveCount(2);
    });

    it('saves the remaining lines without persisting their uids', function () {
        $removed = InventoryItems::factory()->create(['requires_expiry' => false, 'is_active' => true]);
        $kept = InventoryItems::factory()->create(['requires_expiry' => false, 'is_active' => true]);

        receivingForm()
            ->call('addItem')
            ->call('addItem')
            ->set('form.items.1.inventory_item_id', $removed->id)
            ->set('form.items.1.storage_location_id', $this->location->id)
            ->set('form.items.1.quantity', 3)
            ->set('form.items.1.unit_cost', 5)
            ->set('form.items.2.inventory_item_id', $kept->id)
            ->set('form.items.2.storage_location_id', $this->location->id)
            ->set('form.items.2.quantity', 7)
            ->set('form.items.2.unit_cost', 5)
            ->call('removeItem', 1)
            ->call('save')
            ->assertHasNoErrors();

        $batches = InventoryBatches::orderBy('id')->get();

        expect($batches->pluck('inventory_item_id')->all())->toBe([$this->item->id, $kept->id])
            ->and($batches->pluck('received_qty')->all())->toBe([10, 7])
            ->and($batches->every(fn (InventoryBatches $batch) => ! array_key_exists('uid', $batch->getAttributes())))->toBeTrue()
            ->and(array_key_exists('uid', StockReceipts::sole()->getAttributes()))->toBeFalse();
    });
});

it('rejects a received quantity above the one million limit', function () {
    receivingForm()
        ->set('form.items.0.quantity', 2_000_000_000_000)
        ->call('save')
        ->assertHasErrors(['form.items.0.quantity' => 'max']);

    expect(StockReceipts::count())->toBe(0);
});

it('asks to confirm a receipt with its supplier and totals before anything is written', function () {
    receivingForm()
        ->set('form.items.0.quantity', 1500)
        ->call('review')
        ->assertHasNoErrors()
        ->assertDispatched('receipt-ready', message: "Supplier {$this->supplier->name}: 1 line, 1,500 units. A receipt can't be edited after saving.");

    expect(StockReceipts::count())->toBe(0)
        ->and(InventoryBatches::count())->toBe(0);
});

it('does not ask to confirm a receipt that saving would reject', function (string $property, mixed $value, string $error) {
    receivingForm()
        ->set($property, $value)
        ->call('review')
        ->assertHasErrors($error)
        ->assertNotDispatched('receipt-ready');

    expect(StockReceipts::count())->toBe(0);
})->with([
    'no delivery date' => ['form.delivery_date', '', 'form.delivery_date'],
    'no attachment' => ['attachments', [], 'attachments'],
]);

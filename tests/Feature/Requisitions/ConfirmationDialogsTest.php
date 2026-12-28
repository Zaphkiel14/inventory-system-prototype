<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\Approvals;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->requester = User::factory()->create(['name' => 'Jane Requester']);
    $this->staff = User::factory()->create(['name' => 'Mark Staff']);
    $this->actingAs($this->staff);
    fakeAreaHierarchy();
    InventoryCategories::factory()->create();

    $this->receipt = StockReceipts::create([
        'supplier_id' => Suppliers::factory()->create()->id,
        'received_by' => $this->staff->id,
        'reference_number' => 'DR-CD',
        'received_date' => today(),
        'delivery_date' => now(),
        'status' => 'complete_delivery',
    ]);
    $this->location = StorageLocations::factory()->create();
    $this->paper = InventoryItems::factory()->create(['name' => 'A4 Copy Paper', 'requires_expiry' => false, 'is_active' => true]);
    $this->pens = InventoryItems::factory()->create(['name' => 'Ballpoint Pen', 'requires_expiry' => false, 'is_active' => true]);

    foreach ([[$this->paper, 50], [$this->pens, 10]] as [$item, $qty]) {
        InventoryBatches::create([
            'inventory_item_id' => $item->id,
            'stock_receipt_id' => $this->receipt->id,
            'storage_location_id' => $this->location->id,
            'received_qty' => $qty,
            'remaining_qty' => $qty,
            'received_at' => now(),
            'unit_cost' => 10,
        ]);
    }
});

/**
 * @param  array<int, array{0: InventoryItems, 1: int}>  $lines
 */
function dialogRequest(array $lines, RequisitionStatus $status = RequisitionStatus::Pending): Requisitions
{
    static $n = 0;
    $n++;

    $requisition = Requisitions::create([
        'request_number' => sprintf('REQ-DLG-%04d', $n),
        'user_id' => test()->requester->id,
        'status' => $status,
        'purpose' => 'Dialog test',
        'submitted_at' => now(),
    ]);

    foreach ($lines as [$item, $qty]) {
        $approved = $status === RequisitionStatus::Pending ? null : $qty;
        $requisition->items()->create([
            'inventory_item_id' => $item->id,
            'requested_qty' => $qty,
            'available_qty' => $qty,
            'approved_qty' => $approved,
            'released_qty' => 0,
            'outstanding_qty' => $approved ?? 0,
        ]);
    }

    return $requisition->load('items');
}

describe('confirm-approve dialog', function () {
    test('bad input shows errors and opens nothing', function () {
        $requisition = dialogRequest([[$this->paper, 5]]);

        Livewire::withoutLazyLoading()->test(RequisitionList::class)
            ->call('openRequest', $requisition->id)
            ->call('confirmApprove') // no RIS number, fund cluster or designation
            ->assertHasErrors(['approvalForm.ris_number', 'approvalForm.fund_cluster', 'approvalForm.approved_by_designation'])
            ->assertNotDispatched('modal-show', name: 'confirm-approve');
    });

    test('a negative quantity is refused before the dialog opens', function () {
        $requisition = dialogRequest([[$this->paper, 5]]);
        $line = $requisition->items->first();

        fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
            ->set("approvalForm.approved.{$line->id}", -1)
            ->call('confirmApprove')
            ->assertHasErrors()
            ->assertNotDispatched('modal-show', name: 'confirm-approve');
    });

    test('good input opens the dialog and changes nothing in the database', function () {
        $requisition = dialogRequest([[$this->paper, 5]]);

        fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
            ->call('confirmApprove')
            ->assertHasNoErrors()
            ->assertDispatched('modal-show', name: 'confirm-approve');

        expect($requisition->fresh()->status)->toBe(RequisitionStatus::Pending)
            ->and($requisition->items->first()->fresh()->approved_qty)->toBeNull()
            ->and(Approvals::count())->toBe(0)
            ->and(InventoryTransactions::count())->toBe(0);
    });

    test('the summary counts lines, units and reduced lines', function () {
        $requisition = dialogRequest([[$this->paper, 20], [$this->pens, 15]]);
        [$paper, $pens] = $requisition->items;

        $page = Livewire::withoutLazyLoading()->test(RequisitionList::class)
            ->call('openRequest', $requisition->id)
            ->set("approvalForm.approved.{$paper->id}", 12)
            ->set("approvalForm.approved.{$pens->id}", 0);

        expect($page->instance()->approvalSummary)->toBe(['lines' => 1, 'units' => 12, 'reduced' => 2]);

        $page->set("approvalForm.approved.{$paper->id}", 20)
            ->set("approvalForm.approved.{$pens->id}", 15);

        expect($page->instance()->approvalSummary)->toBe(['lines' => 2, 'units' => 35, 'reduced' => 0]);
    });

    test('approve still commits quantities, writes no ledger row and closes the dialog', function () {
        $requisition = dialogRequest([[$this->paper, 20]]);
        $line = $requisition->items->first();

        fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
            ->set("approvalForm.approved.{$line->id}", 12)
            ->call('confirmApprove')
            ->call('approve')
            ->assertHasNoErrors()
            ->assertDispatched('modal-close', name: 'confirm-approve');

        expect($requisition->fresh()->status)->toBe(RequisitionStatus::Approved)
            ->and($line->fresh()->outstanding_qty)->toBe(12)
            ->and(Approvals::count())->toBe(1)
            ->and(InventoryTransactions::count())->toBe(0)
            ->and((int) InventoryBatches::sum('remaining_qty'))->toBe(60);
    });

    test('approve fails when another request took the stock after the dialog opened', function () {
        $requisition = dialogRequest([[$this->paper, 5]]);

        $page = fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
            ->call('confirmApprove')
            ->assertHasNoErrors()
            ->assertDispatched('modal-show', name: 'confirm-approve');

        dialogRequest([[$this->paper, 48]], RequisitionStatus::Approved);

        $page->call('approve')
            ->assertHasErrors()
            ->assertDispatched('modal-close', name: 'confirm-approve');

        expect($requisition->fresh()->status)->toBe(RequisitionStatus::Pending)
            ->and(Approvals::count())->toBe(0)
            ->and(InventoryTransactions::count())->toBe(0);
    });

    test('a failing approve closes the dialog so the errors show on the panel', function () {
        $requisition = dialogRequest([[$this->paper, 5]]);
        $line = $requisition->items->first();

        fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
            ->set("approvalForm.approved.{$line->id}", 6)
            ->call('approve')
            ->assertHasErrors()
            ->assertDispatched('modal-close', name: 'confirm-approve');

        expect(Approvals::count())->toBe(0);
    });
});

describe('confirm-release dialog', function () {
    test('bad input opens nothing', function () {
        $requisition = dialogRequest([[$this->paper, 5]], RequisitionStatus::Approved);
        $line = $requisition->items->first();

        Livewire::withoutLazyLoading()->test(RequisitionList::class)
            ->call('openRequest', $requisition->id)
            ->set('releaseForm.received_by', '')
            ->call('confirmRelease')
            ->assertHasErrors()
            ->assertNotDispatched('modal-show', name: 'confirm-release');
    });

    test('a failed release keeps the dialog open with errors and moves no stock', function () {
        $requisition = dialogRequest([[$this->paper, 5], [$this->pens, 4]], RequisitionStatus::Approved);
        [, $pens] = $requisition->items;

        // Stock disappears between the preview and the confirmation.
        InventoryBatches::query()->where('inventory_item_id', $this->pens->id)->update(['remaining_qty' => 2]);

        Livewire::withoutLazyLoading()->test(RequisitionList::class)
            ->call('openRequest', $requisition->id)
            ->set("releaseForm.release.{$pens->id}", 4)
            ->call('release')
            ->assertHasErrors("releaseForm.release.{$pens->id}")
            ->assertNotDispatched('modal-close', name: 'confirm-release')
            ->assertSee("The release didn't go through", false);

        expect(StockIssuances::count())->toBe(0)
            ->and(InventoryTransactions::count())->toBe(0)
            ->and((int) InventoryBatches::where('inventory_item_id', $this->paper->id)->sum('remaining_qty'))->toBe(50);
    });

    test('a successful release closes the dialog', function () {
        $requisition = dialogRequest([[$this->paper, 5]], RequisitionStatus::Approved);

        Livewire::withoutLazyLoading()->test(RequisitionList::class)
            ->call('openRequest', $requisition->id)
            ->call('confirmRelease')
            ->assertDispatched('modal-show', name: 'confirm-release')
            ->call('release')
            ->assertHasNoErrors()
            ->assertDispatched('modal-close', name: 'confirm-release');

        expect(StockIssuances::count())->toBe(1)
            ->and((int) InventoryBatches::where('inventory_item_id', $this->paper->id)->sum('remaining_qty'))->toBe(45);
    });
});

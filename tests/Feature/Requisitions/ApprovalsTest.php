<?php

use App\Enums\ApprovalDecision;
use App\Enums\RequisitionStatus;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\Approvals;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->requester = User::factory()->create(['name' => 'Jane Requester']);
    $this->approver = User::factory()->create(['name' => 'Mark Approver']);
    $this->actingAs($this->approver);
    fakeAreaHierarchy();

    InventoryCategories::factory()->create();

    $receipt = StockReceipts::create([
        'supplier_id' => Suppliers::factory()->create()->id,
        'received_by' => $this->approver->id,
        'reference_number' => 'DR-001',
        'received_date' => today(),
        'delivery_date' => now(),
        'status' => 'complete_delivery',
    ]);

    $this->paper = InventoryItems::factory()->create(['name' => 'A4 Copy Paper', 'is_active' => true]);
    $this->pens = InventoryItems::factory()->create(['name' => 'Ballpoint Pen', 'is_active' => true]);

    $location = StorageLocations::factory()->create();

    foreach ([[$this->paper, 50], [$this->pens, 10]] as [$item, $qty]) {
        InventoryBatches::create([
            'inventory_item_id' => $item->id,
            'stock_receipt_id' => $receipt->id,
            'storage_location_id' => $location->id,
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
function pendingRequest(array $lines, ?User $by = null, string $purpose = 'Monthly supplies'): Requisitions
{
    static $n = 0;
    $n++;

    $requisition = Requisitions::create([
        'request_number' => sprintf('REQ-TEST-%04d', $n),
        'user_id' => ($by ?? test()->requester)->id,
        'status' => RequisitionStatus::Pending,
        'purpose' => $purpose,
        'submitted_at' => now(),
    ]);

    foreach ($lines as [$item, $qty]) {
        $requisition->items()->create([
            'inventory_item_id' => $item->id,
            'requested_qty' => $qty,
            'available_qty' => 0,
            'approved_qty' => null,
        ]);
    }

    return $requisition->load('items');
}

test('the requisitions page renders', function () {
    $this->get(route('requisitions.index'))->assertOk()->assertSee('Requisitions');
});

test('the pending filter lists pending requests only', function () {
    pendingRequest([[$this->paper, 1]], purpose: 'Waiting one');
    pendingRequest([[$this->paper, 1]], purpose: 'Done one')->update(['status' => RequisitionStatus::Approved]);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->set('status', 'pending')
        ->assertSee('Waiting one')
        ->assertDontSee('Done one')
        ->set('status', 'all')
        ->assertSee('Done one');
});

test('reviewing pre-fills approved quantities capped by free stock', function () {
    $requisition = pendingRequest([[$this->paper, 20], [$this->pens, 15]]);
    [$paper, $pens] = $requisition->items;

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->assertSet("approvalForm.approved.{$paper->id}", 20)
        ->assertSet("approvalForm.approved.{$pens->id}", 10);
});

test('approving records the decision and keeps every quantity', function () {
    $requisition = pendingRequest([[$this->paper, 20], [$this->pens, 15]]);
    [$paper, $pens] = $requisition->items;

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
        ->set("approvalForm.approved.{$paper->id}", 12)
        ->set("approvalForm.approved.{$pens->id}", 0)
        ->set('approvalForm.remarks', 'Pens next month')
        ->call('approve')
        ->assertHasNoErrors();

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Approved);

    $paper->refresh();
    expect($paper->requested_qty)->toBe(20)
        ->and($paper->approved_qty)->toBe(12)
        ->and($paper->released_qty)->toBe(0)
        ->and($paper->outstanding_qty)->toBe(12);

    expect($pens->fresh()->approved_qty)->toBe(0)
        ->and($pens->fresh()->outstanding_qty)->toBe(0);

    $approval = Approvals::sole();
    expect($approval->decision)->toBe(ApprovalDecision::Approved)
        ->and($approval->user_id)->toBe($this->approver->id)
        ->and($approval->remarks)->toBe('Pens next month')
        ->and($approval->decided_at)->not->toBeNull();
});

test('approval never moves stock', function () {
    $requisition = pendingRequest([[$this->paper, 20]]);

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
        ->call('approve')
        ->assertHasNoErrors();

    expect((int) InventoryBatches::sum('remaining_qty'))->toBe(60)
        ->and(InventoryTransactions::count())->toBe(0);
});

test('cannot approve more than was requested', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);
    $line = $requisition->items->first();

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
        ->set("approvalForm.approved.{$line->id}", 6)
        ->call('approve')
        ->assertHasErrors("approvalForm.approved.{$line->id}");

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Pending);
});

test('stock already committed to another request cannot be approved twice', function () {
    $first = pendingRequest([[$this->paper, 40]]);
    $second = pendingRequest([[$this->paper, 40]]);

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $first->id))->call('approve')->assertHasNoErrors();

    $line = $second->items->first();

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $second->id))
        ->assertSet("approvalForm.approved.{$line->id}", 10) // 50 on hand - 40 committed
        ->set("approvalForm.approved.{$line->id}", 11)
        ->call('approve')
        ->assertHasErrors("approvalForm.approved.{$line->id}");
});

test('approving nothing at all is refused', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);
    $line = $requisition->items->first();

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
        ->set("approvalForm.approved.{$line->id}", 0)
        ->call('approve')
        ->assertHasErrors('approvalForm.approved');
});

test('rejecting requires remarks and records the decision', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->call('reject')
        ->assertHasErrors('approvalForm.remarks')
        ->set('approvalForm.remarks', 'Not in budget')
        ->call('reject')
        ->assertHasNoErrors();

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Rejected)
        ->and($requisition->items->first()->fresh()->approved_qty)->toBe(0)
        ->and(Approvals::sole()->decision)->toBe(ApprovalDecision::Rejected)
        ->and(Approvals::sole()->remarks)->toBe('Not in budget');
});

test('a request that is no longer pending cannot be decided', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);

    $page = fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id));

    // The requester cancels while the approver has the request open.
    $requisition->update(['status' => RequisitionStatus::Cancelled]);

    $page->call('approve')->assertHasErrors('approvalForm.requisition_id');

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Cancelled)
        ->and(Approvals::count())->toBe(0);
});

test('approval decisions are permanent', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);
    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $requisition->id))
        ->call('approve')
        ->assertHasNoErrors();

    expect(fn () => Approvals::sole()->update(['remarks' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => Approvals::sole()->delete())->toThrow(LogicException::class);
});

test('the reject confirmation opens only once a valid reason is given', function (string $remarks) {
    $requisition = pendingRequest([[$this->paper, 5]]);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->set('approvalForm.remarks', $remarks)
        ->call('confirmReject')
        ->assertHasErrors('approvalForm.remarks')
        ->assertNotDispatched('modal-show', name: 'confirm-reject');

    expect(Approvals::count())->toBe(0);
})->with([
    'no reason' => '',
    'a reason that is too long' => str_repeat('a', 256),
]);

test('confirming the rejection step decides nothing yet', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->set('approvalForm.remarks', 'Not in budget')
        ->call('confirmReject')
        ->assertHasNoErrors()
        ->assertDispatched('modal-show', name: 'confirm-reject');

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Pending)
        ->and(Approvals::count())->toBe(0);
});

test('a reason removed behind the confirmation still blocks the rejection and closes the dialog', function () {
    $requisition = pendingRequest([[$this->paper, 5]]);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->set('approvalForm.remarks', '')
        ->call('reject')
        ->assertHasErrors('approvalForm.remarks')
        ->assertDispatched('modal-close', name: 'confirm-reject');

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Pending);
});

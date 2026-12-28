<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Inventory\Stocks;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->staff = User::factory()->create();
    $this->actingAs($this->staff);
    fakeAreaHierarchy();
    InventoryCategories::factory()->create();

    $this->pending = Requisitions::create([
        'request_number' => 'REQ-SEC-REV-1',
        'tracking_code' => 'TRK-SECREV01',
        'requester_name' => 'Someone Else',
        'supervisor_name' => 'Boss',
        'designation' => 'Accounting Section (AS)',
        'status' => RequisitionStatus::Pending,
        'purpose' => 'Supplies',
        'submitted_at' => now(),
    ]);
    $this->pending->items()->create([
        'inventory_item_id' => InventoryItems::factory()->create()->id,
        'requested_qty' => 5,
        'available_qty' => 5,
        'approved_qty' => null,
        'released_qty' => 0,
        'outstanding_qty' => 0,
    ]);
});

test('the requisition ids on the approval and release forms cannot be set by the client', function (string $property) {
    expect(fn () => Livewire::withoutLazyLoading()->test(RequisitionList::class)->set($property, $this->pending->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['approvalForm.requisition_id', 'releaseForm.requisition_id']);

test('approving without opening a request or with missing header fields changes nothing', function () {
    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('confirmApprove')
        ->assertHasErrors();

    expect($this->pending->fresh()->status)->toBe(RequisitionStatus::Pending);
});

test('approve cannot be replayed once the request is decided', function () {
    $line = $this->pending->items()->first();

    $page = fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $this->pending->id))
        ->set("approvalForm.approved.{$line->id}", 0);

    $page->call('approve');
    $statusAfterFirst = $this->pending->fresh()->status;

    $approvalsAfterFirst = $this->pending->approvals()->count();

    try {
        $page->call('approve');
    } catch (Throwable) {
        // A rejected replay is fine.
    }

    expect($this->pending->approvals()->count())->toBe($approvalsAfterFirst)
        ->and($this->pending->fresh()->status)->toBe($statusAfterFirst);
});

test('a crafted approved quantity above the requested or free amount is refused', function () {
    $line = $this->pending->items()->first();

    fillRisHeader(Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('openRequest', $this->pending->id))
        ->set("approvalForm.approved.{$line->id}", 9999)
        ->call('approve')
        ->assertHasErrors();

    expect($this->pending->fresh()->status)->toBe(RequisitionStatus::Pending);
});

test('cancel only works on the signed-in user\'s own pending request', function () {
    Livewire::withoutLazyLoading()->test(RequisitionList::class)->call('cancel', $this->pending->id);

    expect($this->pending->fresh()->status)->toBe(RequisitionStatus::Pending);
});

test('a tampered stock layout falls back to cards and a hostile cookie is ignored', function () {
    Livewire::withoutLazyLoading()->test(Stocks::class)
        ->set('layout', '<script>alert(1)</script>')
        ->assertSet('layout', 'cards');

    Livewire::withoutLazyLoading()->withCookie(Stocks::LAYOUT_COOKIE, '"><img src=x>')
        ->test(Stocks::class)
        ->assertSet('layout', 'cards');
});

test('the stock page size is not a public property the client could set', function () {
    expect(property_exists(Stocks::class, 'perPage'))->toBeFalse();
});

test('error pages render for guests and never show exception details', function (int $status) {
    auth()->logout();

    $this->get('/definitely-not-a-page')
        ->assertNotFound()
        ->assertDontSee('vendor/')
        ->assertDontSee('Stack trace')
        ->assertDontSee(base_path());
})->with([404]);

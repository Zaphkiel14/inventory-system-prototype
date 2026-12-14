<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Dashboard;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\Approvals;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    InventoryCategories::factory()->create();
    $this->item = InventoryItems::factory()->create(['requires_expiry' => false, 'is_active' => true]);
    $this->batch = InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id,
        'received_qty' => 50,
        'remaining_qty' => 50,
        'expiration_date' => null,
    ]);
});

function listRequest(RequisitionStatus $status, array $attributes = []): Requisitions
{
    $released = $status === RequisitionStatus::PartiallyIssued ? 4 : null;

    return Requisitions::factory()
        ->withLine(test()->item, 10, $released)
        ->create(['status' => $status, ...$attributes]);
}

function requisitionList(): Testable
{
    return Livewire::withoutLazyLoading()->test(RequisitionList::class);
}

/** An approval window on a pending request, filled in but not yet submitted. */
function reviewWindow(Requisitions $requisition): Testable
{
    return fillRisHeader(requisitionList()->call('openRequest', $requisition->id));
}

test('every status chip counts its requests and needs action is the default', function () {
    foreach ([
        [RequisitionStatus::Pending, 3],
        [RequisitionStatus::Approved, 2],
        [RequisitionStatus::PartiallyIssued, 1],
        [RequisitionStatus::Issued, 4],
        [RequisitionStatus::Rejected, 1],
    ] as [$status, $count]) {
        Requisitions::factory()->count($count)->create(['status' => $status]);
    }

    $page = requisitionList()
        ->assertSet('status', 'action')
        ->assertSeeHtml('data-test="status-chip-action"')
        ->assertDontSeeHtml('data-test="status-chip-release"');

    expect($page->instance()->statusCounts)->toBe([
        'action' => 6,
        'pending' => 3,
        'approved' => 2,
        'partially_issued' => 1,
        'issued' => 4,
        'rejected' => 1,
        'cancelled' => 0,
        'all' => 11,
    ])->and($page->instance()->requests->total())->toBe(6);
});

test('each filter lists exactly its own statuses', function (string $filter, array $expected) {
    foreach (RequisitionStatus::cases() as $status) {
        listRequest($status);
    }

    $listed = requisitionList()->set('status', $filter)->instance()->requests;

    expect(collect($listed->items())->map(fn (Requisitions $row) => $row->status->value)->sort()->values()->all())
        ->toBe(collect($expected)->sort()->values()->all());
})->with([
    'needs action' => ['action', ['pending', 'approved', 'partially_issued']],
    'to release' => ['release', ['approved', 'partially_issued']],
    'pending' => ['pending', ['pending']],
    'approved' => ['approved', ['approved']],
    'partially issued' => ['partially_issued', ['partially_issued']],
    'issued' => ['issued', ['issued']],
    'rejected' => ['rejected', ['rejected']],
    'cancelled' => ['cancelled', ['cancelled']],
    'all' => ['all', ['pending', 'approved', 'partially_issued', 'issued', 'rejected', 'cancelled']],
]);

test('the dashboard ready-to-release count matches the list it links to', function () {
    listRequest(RequisitionStatus::Approved);
    listRequest(RequisitionStatus::PartiallyIssued);
    listRequest(RequisitionStatus::Pending);
    listRequest(RequisitionStatus::Issued);

    $list = requisitionList()->set('status', 'release');

    expect(Livewire::test(Dashboard::class)->instance()->readyToRelease)->toBe(2)
        ->and($list->instance()->requests->total())->toBe(2)
        ->and($list->instance()->statusCounts['release'])->toBe(2);
    $list->assertSeeHtml('data-test="status-chip-release"');
});

test('a request opens on the panel its status calls for', function (RequisitionStatus $status, string $panel) {
    $requisition = listRequest($status);

    $page = requisitionList()
        ->call('openRequest', $requisition->id)
        ->assertHasNoErrors()
        ->assertSet('openId', $requisition->id)
        ->assertSet('panel', $panel)
        ->assertDispatched('modal-show', name: 'request-detail');

    $panel === 'review' ? $page->assertSeeHtml('wire:click="approve"') : $page->assertDontSeeHtml('wire:click="approve"');
    $panel === 'release' ? $page->assertSeeHtml('wire:click="confirmRelease"') : $page->assertDontSeeHtml('wire:click="confirmRelease"');
})->with([
    'pending' => [RequisitionStatus::Pending, 'review'],
    'approved' => [RequisitionStatus::Approved, 'release'],
    'partially issued' => [RequisitionStatus::PartiallyIssued, 'release'],
    'issued' => [RequisitionStatus::Issued, 'summary'],
    'rejected' => [RequisitionStatus::Rejected, 'summary'],
    'cancelled' => [RequisitionStatus::Cancelled, 'summary'],
]);

test('a fully issued request with several issuances opens its summary', function () {
    $requisition = listRequest(RequisitionStatus::Approved);
    $line = $requisition->items()->sole();

    foreach ([4, 6] as $quantity) {
        requisitionList()
            ->call('openRequest', $requisition->id)
            ->set("releaseForm.release.{$line->id}", $quantity)
            ->call('release')
            ->assertHasNoErrors();
    }

    $numbers = StockIssuances::query()->pluck('issuance_number');
    expect($numbers)->toHaveCount(2);

    requisitionList()
        ->call('openRequest', $requisition->id)
        ->assertSet('panel', 'summary')
        ->assertSee($numbers[0])
        ->assertSee($numbers[1]);
});

test('cancelling from its own window turns the review panel into the summary', function () {
    $requisition = listRequest(RequisitionStatus::Pending, ['user_id' => $this->user->id]);

    requisitionList()
        ->call('openRequest', $requisition->id)
        ->call('cancel', $requisition->id)
        ->assertSet('panel', 'summary')
        ->assertSet('approvalForm.requisition_id', null)
        ->assertDontSeeHtml('wire:click="approve"');

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Cancelled);
});

test('a request someone else decides while the window is open cannot be decided again', function (string $action) {
    $requisition = listRequest(RequisitionStatus::Pending);
    $mine = reviewWindow($requisition)->set('approvalForm.remarks', 'Mine');

    reviewWindow($requisition)->call('approve')->assertHasNoErrors();

    $mine->call($action)->assertHasErrors('approvalForm.requisition_id');

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Approved)
        ->and(Approvals::count())->toBe(1);
})->with(['approve', 'reject']);

test('a request someone else releases while the window is open moves no more stock', function () {
    $requisition = listRequest(RequisitionStatus::Approved);
    $mine = requisitionList()->call('openRequest', $requisition->id);

    requisitionList()->call('openRequest', $requisition->id)->call('release')->assertHasNoErrors();

    $mine->call('release')->assertHasErrors('releaseForm.requisition_id');

    expect(StockIssuances::count())->toBe(1)
        ->and(InventoryTransactions::count())->toBe(1)
        ->and($this->batch->fresh()->remaining_qty)->toBe(40);
});

test('a stale release cannot exceed what someone else left outstanding', function () {
    $requisition = listRequest(RequisitionStatus::Approved);
    $line = $requisition->items()->sole();
    $mine = requisitionList()->call('openRequest', $requisition->id); // pre-filled with all 10

    requisitionList()
        ->call('openRequest', $requisition->id)
        ->set("releaseForm.release.{$line->id}", 7)
        ->call('release')
        ->assertHasNoErrors();

    $mine->call('release')->assertHasErrors("releaseForm.release.{$line->id}");

    expect(StockIssuances::count())->toBe(1)
        ->and($line->fresh()->released_qty)->toBe(7)
        ->and($this->batch->fresh()->remaining_qty)->toBe(43);
});

test('an action for a stage the request is not in does nothing', function (RequisitionStatus $status, string $action) {
    $requisition = listRequest($status);
    $ledger = InventoryTransactions::count();
    $page = requisitionList()->call('openRequest', $requisition->id);

    $page->call($action);

    expect($requisition->fresh()->status)->toBe($status)
        ->and(InventoryTransactions::count())->toBe($ledger)
        ->and(StockIssuances::count())->toBe(0)
        ->and(Approvals::count())->toBe(0);
})->with([
    'release a pending request' => [RequisitionStatus::Pending, 'release'],
    'approve an approved request' => [RequisitionStatus::Approved, 'approve'],
    'reject an approved request' => [RequisitionStatus::Approved, 'reject'],
    'release a rejected request' => [RequisitionStatus::Rejected, 'release'],
    'approve a cancelled request' => [RequisitionStatus::Cancelled, 'approve'],
]);

test('the open parameter opens that request on load', function () {
    $requisition = listRequest(RequisitionStatus::Pending);

    Livewire::withoutLazyLoading()
        ->withQueryParams(['open' => (string) $requisition->id])
        ->test(RequisitionList::class)
        ->assertSet('openId', $requisition->id)
        ->assertSet('panel', 'review')
        ->assertDispatched('modal-show', name: 'request-detail');
});

test('a junk open parameter opens nothing and breaks nothing', function (mixed $open) {
    listRequest(RequisitionStatus::Pending);

    Livewire::withoutLazyLoading()
        ->withQueryParams(['open' => $open])
        ->test(RequisitionList::class)
        ->assertOk()
        ->assertSet('openId', null)
        ->assertSet('panel', null)
        ->assertNotDispatched('modal-show', name: 'request-detail');
})->with([
    'text' => ['abc'],
    'negative' => ['-1'],
    'decimal' => ['1.5'],
    'unknown id' => ['999999'],
    'overflowing id' => ['99999999999999999999999'],
    'array' => [['1']],
]);

test('opening a request that does not exist shows a toast', function () {
    requisitionList()
        ->call('openRequest', 999999)
        ->assertHasNoErrors()
        ->assertSet('openId', null)
        ->assertDispatched('toast-show');
});

test('closing the window forgets the open request', function () {
    $requisition = listRequest(RequisitionStatus::Approved);

    requisitionList()
        ->call('openRequest', $requisition->id)
        ->call('closeRequest')
        ->assertSet('openId', null)
        ->assertSet('open', '')
        ->assertSet('releaseForm.requisition_id', null);
});

test('a junk status falls back to needs action', function (mixed $status) {
    Livewire::withoutLazyLoading()
        ->withQueryParams(['status' => $status])
        ->test(RequisitionList::class)
        ->assertOk()
        ->assertSet('status', 'action');
})->with(['text' => ['bogus'], 'old value' => ['releasable']]);

test('the old page addresses redirect to the matching filter', function (string $route, string $status) {
    $this->get(route($route))->assertRedirect(route('requisitions.index', ['status' => $status]));
})->with([
    'requests' => ['requisitions.requests', 'all'],
    'approvals' => ['requisitions.approvals', 'pending'],
    'issuances' => ['requisitions.issuances', 'release'],
]);

test('an old address keeps its own status and search', function () {
    $this->get(route('requisitions.approvals', ['status' => 'rejected', 'q' => 'ward']))
        ->assertRedirect(route('requisitions.index', ['status' => 'rejected', 'q' => 'ward']));
});

test('guests are sent to the login page', function (string $route) {
    auth()->logout();

    $this->get(route($route))->assertRedirect(route('login'));
})->with(['requisitions.index', 'requisitions.requests', 'requisitions.approvals', 'requisitions.issuances']);

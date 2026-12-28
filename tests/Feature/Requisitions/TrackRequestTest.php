<?php

use App\Enums\ApprovalDecision;
use App\Enums\RequisitionStatus;
use App\Livewire\Portal\RequestForm;
use App\Livewire\Portal\TrackRequest;
use App\Livewire\PublicPortal;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\Approvals;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    InventoryCategories::factory()->create();
    $this->paper = InventoryItems::factory()->create(['name' => 'A4 Copy Paper', 'is_active' => true]);

    $this->requisition = Requisitions::create([
        'request_number' => 'REQ-TEST-0001',
        'tracking_code' => 'TRK-ABCD2345',
        'requester_name' => 'Juan Dela Cruz',
        'supervisor_name' => 'Maria Santos',
        'designation' => 'Accounting Section (AS) · Section · Finance Office',
        'status' => RequisitionStatus::Pending,
        'purpose' => 'Monthly supplies',
        'submitted_at' => now(),
    ]);

    $this->requisition->items()->create([
        'inventory_item_id' => $this->paper->id,
        'requested_qty' => 80,
        'available_qty' => 50,
        'approved_qty' => null,
        'released_qty' => 0,
        'outstanding_qty' => 0,
    ]);

    RateLimiter::clear('track-request:127.0.0.1');
});

test('tracking by code shows status and quantities', function () {
    Livewire::test(TrackRequest::class)
        ->set('code', ' trk-abcd2345 ') // forgiving about case and spaces
        ->call('lookup')
        ->assertHasNoErrors()
        ->assertSet('requisitionId', $this->requisition->id)
        ->assertSee('TRK-ABCD2345')
        ->assertSee(RequisitionStatus::Pending->label())
        ->assertSee('Juan Dela Cruz')
        ->assertSee('Requesting area')
        ->assertSee('Accounting Section')
        ->assertSeeInOrder(['A4 Copy Paper', '80', 'Pending', '0']);
});

test('tracking reflects the approval decision and remarks', function () {
    $this->requisition->items()->update(['approved_qty' => 40, 'outstanding_qty' => 40]);
    $this->requisition->update(['status' => RequisitionStatus::Approved]);
    Approvals::create([
        'requisition_id' => $this->requisition->id,
        'user_id' => User::factory()->create(['name' => 'Staff Approver'])->id,
        'decision' => ApprovalDecision::Approved,
        'remarks' => 'Half now, rest next month.',
        'decided_at' => now(),
    ]);

    Livewire::test(TrackRequest::class)
        ->set('code', 'TRK-ABCD2345')
        ->call('lookup')
        ->assertSee(RequisitionStatus::Approved->label())
        ->assertSee('Half now, rest next month.')
        ->assertSeeInOrder(['A4 Copy Paper', '80', '40'])
        ->assertDontSee('Staff Approver'); // no staff names on the public page
});

test('issuing a public request pre-fills the requester as receiver', function () {
    $this->requisition->items()->update(['approved_qty' => 40, 'outstanding_qty' => 40]);
    $this->requisition->update(['status' => RequisitionStatus::Approved]);

    $form = Livewire::actingAs(User::factory()->create())
        ->test(RequisitionList::class)
        ->call('openRequest', $this->requisition->id);

    $form->assertSet('releaseForm.received_by', 'Juan Dela Cruz');
});

test('an unknown code shows a not-found message', function () {
    Livewire::test(TrackRequest::class)
        ->set('code', 'TRK-NOPE0000')
        ->call('lookup')
        ->assertSet('requisitionId', null)
        ->assertSee('No request found for that tracking number')
        ->assertDontSee('Juan Dela Cruz');
});

test('the internal request number cannot be used to track', function () {
    Livewire::test(TrackRequest::class)
        ->set('code', 'REQ-TEST-0001')
        ->call('lookup')
        ->assertSet('requisitionId', null);
});

test('lookups are rate limited', function () {
    $component = Livewire::test(TrackRequest::class)->set('code', 'TRK-NOPE0000');

    foreach (range(1, TrackRequest::MAX_LOOKUPS) as $_) {
        $component->call('lookup')->assertHasNoErrors();
    }

    $component->call('lookup')->assertHasErrors('code');
});

test('"track this request" switches to the tracking tab and looks it up', function () {
    Livewire::test(RequestForm::class)
        ->set('trackingCode', 'TRK-ABCD2345')
        ->call('track')
        ->assertDispatched('track-request', code: 'TRK-ABCD2345');

    Livewire::test(PublicPortal::class)
        ->dispatch('track-request', code: 'TRK-ABCD2345')
        ->assertSet('tab', 'track');

    Livewire::test(TrackRequest::class)
        ->dispatch('track-request', code: 'TRK-ABCD2345')
        ->assertSet('requisitionId', $this->requisition->id);
});

test('an unknown tab falls back to the request form', function () {
    Livewire::withQueryParams(['tab' => 'bogus'])
        ->test(PublicPortal::class)
        ->assertSet('tab', 'request');
});

function trackSteps(Requisitions $requisition): Testable
{
    return Livewire::test(TrackRequest::class)
        ->set('code', $requisition->tracking_code)
        ->call('lookup');
}

test('the tracker shows the steps and next step for each status', function (
    RequisitionStatus $status,
    ?ApprovalDecision $decision,
    int $releases,
    array $decisionStep,
    array $releaseStep,
    string $nextStep,
) {
    $this->requisition->update(['status' => $status]);

    if ($decision) {
        Approvals::create([
            'requisition_id' => $this->requisition->id,
            'user_id' => User::factory()->create()->id,
            'decision' => $decision,
            'decided_at' => now(),
        ]);
    }

    if ($releases > 0) {
        StockIssuances::factory()->count($releases)->create(['requisition_id' => $this->requisition->id]);
    }

    trackSteps($this->requisition)
        ->assertSeeHtmlInOrder([
            'data-step="submitted" data-state="done"', 'Submitted',
            "data-step=\"decision\" data-state=\"{$decisionStep[0]}\"", $decisionStep[1],
            "data-step=\"release\" data-state=\"{$releaseStep[0]}\"", $releaseStep[1],
            'data-test="tracking-next-step"', $nextStep,
        ])
        ->assertDontSeeHtml('data-test="tracking-closed-note"');
})->with([
    'pending' => [
        RequisitionStatus::Pending, null, 0,
        ['pending', 'Awaiting approval'], ['pending', 'Released'],
        'Waiting for the supply office to review your request.',
    ],
    'approved' => [
        RequisitionStatus::Approved, ApprovalDecision::Approved, 0,
        ['done', 'Approved'], ['pending', 'Released'],
        'Approved. Waiting for the supply office to release your items.',
    ],
    'partly issued' => [
        RequisitionStatus::PartiallyIssued, ApprovalDecision::Approved, 1,
        ['done', 'Approved'], ['partial', 'Partly released'],
        'Some items have been released. The rest are waiting for release.',
    ],
    'issued' => [
        RequisitionStatus::Issued, ApprovalDecision::Approved, 1,
        ['done', 'Approved'], ['done', 'Released'],
        'All approved items have been released.',
    ],
    'rejected without remarks' => [
        RequisitionStatus::Rejected, ApprovalDecision::Rejected, 0,
        ['rejected', 'Rejected'], ['pending', 'Released'],
        'This request was not approved. Submit a new request if you still need the items.',
    ],
    'cancelled' => [
        RequisitionStatus::Cancelled, null, 0,
        ['cancelled', 'Cancelled'], ['pending', 'Released'],
        'This request was cancelled. Submit a new request if you still need the items.',
    ],
]);

test('a cancelled request is not shown as awaiting approval', function () {
    $this->requisition->update(['status' => RequisitionStatus::Cancelled]);

    trackSteps($this->requisition)->assertDontSee('Awaiting approval');
});

test('a rejected request with remarks points to them', function () {
    $this->requisition->update(['status' => RequisitionStatus::Rejected]);
    Approvals::create([
        'requisition_id' => $this->requisition->id,
        'user_id' => User::factory()->create()->id,
        'decision' => ApprovalDecision::Rejected,
        'remarks' => 'Out of budget.',
        'decided_at' => now(),
    ]);

    trackSteps($this->requisition)
        ->assertSee('This request was not approved. See the approver remarks or submit a new request.')
        ->assertSee('Out of budget.');
});

test('a closed request shows that the rest will not be released', function (int $releases, array $releaseStep, string $heading) {
    $this->requisition->update([
        'status' => RequisitionStatus::Issued,
        'closed_at' => now(),
        'closed_by' => User::factory()->create(['name' => 'Staff Closer'])->id,
        'close_reason' => 'Supplier stopped making it.',
    ]);
    StockIssuances::factory()->count($releases)->create(['requisition_id' => $this->requisition->id]);

    trackSteps($this->requisition)
        ->assertSeeHtmlInOrder([
            "data-step=\"release\" data-state=\"{$releaseStep[0]}\"", $releaseStep[1],
            'data-test="tracking-next-step"', 'This request is closed. The remaining items will not be released.',
        ])
        ->assertSeeHtmlInOrder(['data-test="tracking-closed-note"', $heading, 'Supplier stopped making it.'])
        ->assertDontSee('Staff Closer'); // no staff names on the public page
})->with([
    'after some releases' => [1, ['partial', 'Closed with balance'], 'Closed with balance'],
    'with nothing released' => [0, ['cancelled', 'Closed'], 'Closed'],
]);

test('a cancelled request does not show Pending as the approved quantity', function () {
    $this->requisition->update(['status' => RequisitionStatus::Cancelled]);

    $page = Livewire::test(TrackRequest::class)
        ->set('code', 'TRK-ABCD2345')
        ->call('lookup')
        ->assertSee(RequisitionStatus::Cancelled->label())
        ->assertDontSee('Pending');

    // Match the rendered HTML: the raw response JSON escapes the dash.
    expect($page->html())->toMatch('/A4 Copy Paper.*?>\s*80\s*<.*?—.*?>\s*0\s*</s');
});

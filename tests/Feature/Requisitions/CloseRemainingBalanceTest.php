<?php

use App\Enums\AuditAction;
use App\Enums\RequisitionStatus;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\AuditLogs;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Models\User;
use App\Notifications\RequisitionStatusUpdated;
use App\Support\MailLogo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    config(['mail.logo_enabled' => true, 'mail.logo_url' => MailLogo::PATH]);
    Notification::fake();
    $this->travelTo('2026-12-14 10:00:00');

    $this->staff = User::factory()->create(['is_admin' => false]);
    $this->actingAs($this->staff);

    InventoryCategories::factory()->create();
    $this->item = InventoryItems::factory()->create(['requires_expiry' => false, 'is_active' => true]);
    $this->batch = InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id,
        'batch_number' => 'BAT-CLOSE',
        'received_qty' => 50,
        'remaining_qty' => 50,
        'expiration_date' => null,
    ]);
});

function closableRequest(RequisitionStatus $status, array $attributes = []): Requisitions
{
    $released = $status === RequisitionStatus::PartiallyIssued ? 4 : null;

    return Requisitions::factory()
        ->withLine(test()->item, 10, $released)
        ->create(['status' => $status, ...$attributes]);
}

function closeModal(Requisitions $requisition, string $reason = 'Ward no longer needs the rest.'): Testable
{
    return Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('confirmClose', $requisition->id)
        ->set('releaseForm.close_reason', $reason);
}

function committedQty(): int
{
    return (int) InventoryItems::query()->withCommittedQty()->findOrFail(test()->item->id)->committed_qty;
}

test('staff can close an approved or partly issued request without moving stock', function (RequisitionStatus $status, int $released, int $committed) {
    $requisition = closableRequest($status);
    $ledgerRows = InventoryTransactions::count();
    expect(committedQty())->toBe($committed);

    closeModal($requisition, '  Ward no longer needs the rest.  ')
        ->call('closeRemaining')
        ->assertHasNoErrors()
        ->assertDispatched('requisition-closed', requisitionId: $requisition->id)
        ->assertSet('closingId', null);

    $requisition->refresh();
    $line = $requisition->items()->sole();

    expect($requisition->status)->toBe(RequisitionStatus::Issued)
        ->and($requisition->wasClosedWithBalance())->toBeTrue()
        ->and($requisition->closed_at->toDateTimeString())->toBe('2026-12-14 10:00:00')
        ->and($requisition->closed_by)->toBe($this->staff->id)
        ->and($requisition->close_reason)->toBe('Ward no longer needs the rest.')
        ->and($line->outstanding_qty)->toBe(0)
        ->and($line->approved_qty)->toBe(10)
        ->and($line->released_qty)->toBe($released)
        ->and(InventoryTransactions::count())->toBe($ledgerRows)
        ->and($this->batch->fresh()->remaining_qty)->toBe(50)
        ->and(committedQty())->toBe(0);

    $log = AuditLogs::query()
        ->where('auditable_type', $requisition->getMorphClass())
        ->where('auditable_id', (string) $requisition->id)
        ->where('action', AuditAction::StatusChanged)
        ->sole();

    expect($log->reason)->toBe('Ward no longer needs the rest.')
        ->and($log->user_id)->toBe($this->staff->id)
        ->and($log->old_values)->toEqual(['status' => $status->value, 'outstanding_qty' => $committed])
        ->and($log->new_values)->toEqual(['status' => 'issued', 'outstanding_qty' => 0]);
})->with([
    'approved' => [RequisitionStatus::Approved, 0, 10],
    'partly issued' => [RequisitionStatus::PartiallyIssued, 4, 6],
]);

test('a closed request leaves the release list', function () {
    $requisition = closableRequest(RequisitionStatus::Approved, ['request_number' => 'REQ-CLOSE-LIST']);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)->assertSee('REQ-CLOSE-LIST');

    closeModal($requisition)->call('closeRemaining');

    Livewire::withoutLazyLoading()->test(RequisitionList::class)->assertDontSee('REQ-CLOSE-LIST');
});

test('closing needs a reason of at least five characters', function (string $reason, string $rule) {
    $requisition = closableRequest(RequisitionStatus::Approved);

    closeModal($requisition, $reason)
        ->call('closeRemaining')
        ->assertHasErrors(['releaseForm.close_reason' => $rule]);

    expect($requisition->fresh()->status)->toBe(RequisitionStatus::Approved)
        ->and($requisition->fresh()->closed_at)->toBeNull()
        ->and(committedQty())->toBe(10);
})->with([
    'blank' => ['', 'required'],
    'only spaces' => ['       ', 'required'],
    'too short' => ['nope', 'min'],
    'too long' => [str_repeat('a', 1001), 'max'],
]);

test('only approved or partly issued requests can be closed', function (RequisitionStatus $status) {
    $requisition = closableRequest($status);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('confirmClose', $requisition->id)
        ->assertSet('closingId', null)
        ->set('releaseForm.close_reason', 'Trying anyway')
        ->call('closeRemaining');

    expect($requisition->fresh()->status)->toBe($status)
        ->and($requisition->fresh()->closed_at)->toBeNull();
})->with([
    RequisitionStatus::Pending,
    RequisitionStatus::Rejected,
    RequisitionStatus::Issued,
    RequisitionStatus::Cancelled,
]);

test('a request cannot be closed twice from a stale window', function () {
    $requisition = closableRequest(RequisitionStatus::Approved);
    $first = closeModal($requisition, 'First reason given');
    $second = closeModal($requisition, 'Second reason given');

    $first->call('closeRemaining')->assertHasNoErrors();
    $second->call('closeRemaining')->assertHasErrors('releaseForm.close_reason');

    expect($requisition->fresh()->close_reason)->toBe('First reason given')
        ->and(AuditLogs::query()->where('action', AuditAction::StatusChanged)->count())->toBe(1);
});

test('the request being closed cannot be swapped from the browser', function () {
    $requisition = closableRequest(RequisitionStatus::Approved);
    $other = closableRequest(RequisitionStatus::Approved);

    closeModal($requisition)->set('closingId', $other->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('the requester is emailed the closure and its reason', function () {
    $requisition = closableRequest(RequisitionStatus::PartiallyIssued, [
        'requester_email' => 'req@gmail.com',
        'request_number' => 'REQ-CLOSE-MAIL',
    ]);

    closeModal($requisition, 'Supplier stopped making this item.')->call('closeRemaining');

    Notification::assertSentOnDemandTimes(RequisitionStatusUpdated::class, 1);
    Notification::assertSentOnDemand(RequisitionStatusUpdated::class, function (RequisitionStatusUpdated $notification) {
        $mail = $notification->toMail((new AnonymousNotifiable)->route('mail', 'req@gmail.com'));
        $html = (string) $mail->render();

        expect($notification)->toBeInstanceOf(ShouldQueue::class)
            ->and($mail->subject)->toBe('Request REQ-CLOSE-MAIL: Closed with balance')
            ->and($html)->toContain('Supplier stopped making this item.')
            ->and($html)->not->toContain('BAT-CLOSE');

        return true;
    });
});

test('the release window offers to close an open balance', function () {
    $requisition = closableRequest(RequisitionStatus::Approved);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->assertSee('Close remaining balance');
});

test('staff see who closed a request and why', function () {
    $this->staff->update(['name' => 'Sam Closer']);
    $requisition = closableRequest(RequisitionStatus::PartiallyIssued);
    closeModal($requisition, 'Ward closed for repairs.')->call('closeRemaining');

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->assertSee('Closed with balance by Sam Closer')
        ->assertSee('Ward closed for repairs.');

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->set('status', 'issued')
        ->assertSee('Closed with balance');
});

<?php

use App\Enums\ApprovalDecision;
use App\Enums\RequisitionStatus;
use App\Livewire\Inventory\AdjustmentCreateForm;
use App\Livewire\Inventory\Items;
use App\Livewire\Inventory\ReceivingCreateForm;
use App\Models\Approvals;
use App\Models\InventoryAdjustments;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\StockReceipts;
use App\Models\User;
use App\Notifications\RequisitionStatusUpdated;
use App\Support\MailLogo;
use Illuminate\Notifications\AnonymousNotifiable;
use Livewire\Livewire;

beforeEach(function () {
    config(['mail.logo_enabled' => true, 'mail.logo_url' => MailLogo::PATH]);
    InventoryCategories::factory()->create();
    $this->staff = User::factory()->create();
});

/** The status email of a rejected request whose one line has the given unit. */
function rejectedStatusMail(User $approver, string $remarks, string $unit = 'ream'): string
{
    $requisition = Requisitions::create([
        'request_number' => 'REQ-SEC-MAIL',
        'requester_name' => 'Juan Dela Cruz',
        'requester_email' => 'req@gmail.com',
        'status' => RequisitionStatus::Rejected,
        'purpose' => 'Supplies',
        'submitted_at' => now(),
    ]);
    $requisition->items()->create([
        'inventory_item_id' => InventoryItems::factory()->create(['unit' => $unit])->id,
        'requested_qty' => 5,
        'available_qty' => 5,
        'released_qty' => 0,
        'outstanding_qty' => 0,
    ]);
    Approvals::create([
        'requisition_id' => $requisition->id,
        'user_id' => $approver->id,
        'decision' => ApprovalDecision::Rejected,
        'decided_at' => now(),
        'remarks' => $remarks,
    ]);

    return (string) (new RequisitionStatusUpdated($requisition))
        ->toMail((new AnonymousNotifiable)->route('mail', 'req@gmail.com'))
        ->render();
}

test('approver remarks cannot inject markup, links or images into the status email', function () {
    $html = rejectedStatusMail($this->staff, "<script>alert(1)</script> [click](http://evil.test) ![x](http://evil.test/p.png) <http://evil.test>\n\n# Heading\n| a | b |");

    expect($html)
        ->toContain('Approver remarks')
        ->not->toContain('<script>')
        ->not->toContain('href="http://evil.test')
        ->not->toContain('src="http://evil.test')
        ->not->toContain('<h1>Heading');
});

test('a unit with an apostrophe is not double encoded in the status email', function () {
    $html = rejectedStatusMail($this->staff, 'No stock', "box (10's)");

    expect($html)->not->toContain('&amp;#039;');
});

test('the new review steps validate and write nothing', function () {
    $this->actingAs($this->staff);

    Livewire::test(AdjustmentCreateForm::class)->call('review')->assertHasErrors();
    Livewire::test(ReceivingCreateForm::class)->call('review')->assertHasErrors();

    expect(InventoryAdjustments::count())->toBe(0)
        ->and(StockReceipts::count())->toBe(0);
});

test('a crafted sort column or direction on the items list never reaches the query', function () {
    $this->actingAs($this->staff);
    InventoryItems::factory()->count(2)->create();

    Livewire::withoutLazyLoading()->test(Items::class)
        ->set('sortBy', 'available_qty desc, (select password from users)')
        ->set('sortDirection', 'asc; drop table users')
        ->assertOk()
        ->set('sortBy', 'available_qty')
        ->assertOk();
});

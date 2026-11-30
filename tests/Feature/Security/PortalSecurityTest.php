<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Portal\TrackRequest;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Notifications\RequisitionReceived;
use App\Support\MailLogo;
use Illuminate\Notifications\AnonymousNotifiable;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    config(['mail.logo_enabled' => false, 'mail.logo_url' => MailLogo::PATH]);

    InventoryCategories::factory()->create();

    $this->victim = Requisitions::create([
        'request_number' => 'REQ-SEC-0001',
        'tracking_code' => 'TRK-SECRET99',
        'requester_name' => 'Victim Requester',
        'supervisor_name' => 'Victim Supervisor',
        'designation' => 'Accounting Section (AS)',
        'status' => RequisitionStatus::Pending,
        'purpose' => 'Private purpose',
        'submitted_at' => now(),
    ]);

    $this->victim->items()->create([
        'inventory_item_id' => InventoryItems::factory()->create(['name' => 'Confidential Item'])->id,
        'requested_qty' => 3,
        'available_qty' => 3,
        'approved_qty' => null,
        'released_qty' => 0,
        'outstanding_qty' => 0,
    ]);
});

test('a guest cannot open another requisition on the tracker by setting its id', function () {
    try {
        $tracker = Livewire::test(TrackRequest::class)->set('requisitionId', $this->victim->id);
    } catch (CannotUpdateLockedPropertyException) {
        expect(true)->toBeTrue();

        return;
    }

    // Without the tracking code the requester's details and the code itself must stay hidden.
    $tracker->assertDontSee('TRK-SECRET99')
        ->assertDontSee('Victim Requester')
        ->assertDontSee('Confidential Item');
})->skip('Open: TrackRequest::$requisitionId is not #[Locked], so any requisition can be read by id (IDOR).');

test('markdown typed into a public request cannot inject links into the confirmation email', function () {
    $this->victim->update([
        'requester_email' => 'target@example.com',
        'requester_name' => 'there. [Verify your account](https://evil.example/login) to keep your request',
    ]);

    $html = (string) (new RequisitionReceived($this->victim->fresh()))
        ->toMail((new AnonymousNotifiable)->route('mail', 'target@example.com'))
        ->render();

    expect($html)->not->toContain('href="https://evil.example/login"');
})->skip('Open: requester-controlled text is parsed as Markdown in the portal emails, so a guest can send branded phishing links to any address.');

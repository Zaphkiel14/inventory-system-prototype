<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Portal\TrackRequest;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Notifications\NewRequisitionSubmitted;
use App\Notifications\RequisitionReceived;
use App\Notifications\RequisitionStatusUpdated;
use App\Support\MailLogo;
use Illuminate\Mail\Markdown;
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
});

test('markdown typed into a public request cannot inject links or images into an email', function (string $notification) {
    $this->victim->update([
        'requester_email' => 'target@example.com',
        'requester_name' => "there. [Verify your account](https://evil.example/login) to keep your request\n\n![pixel](https://evil.example/pixel.png)\n\n<a href=\"https://evil.example/html\">here</a> <https://evil.example/auto>",
        'purpose' => "Supplies\n\n[Open](https://evil.example/purpose)",
    ]);

    $html = (string) (new $notification($this->victim->fresh()))
        ->toMail((new AnonymousNotifiable)->route('mail', 'target@example.com'))
        ->render();

    // Only real tags count: typed HTML may still be shown as escaped text.
    expect($html)->not->toMatch('/<(a|img)\b[^>]*evil\.example/i')
        ->toContain('[Verify your account](https://evil.example/login)');
})->with([
    'request received' => RequisitionReceived::class,
    'status updated' => RequisitionStatusUpdated::class,
    'new request alert to staff' => NewRequisitionSubmitted::class,
]);

test('a name with markdown characters reads normally in both parts of the email', function () {
    $this->victim->update(['requester_name' => "Ana_Marie *Jo* O'Neil & Co"]);

    $mail = (new RequisitionReceived($this->victim->fresh()))->toMail(new AnonymousNotifiable);
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain("Hello Ana_Marie *Jo* O'Neil & Co,")
        ->and(html_entity_decode((string) $mail->render(), ENT_QUOTES))->toContain("Hello Ana_Marie *Jo* O'Neil & Co,");
});

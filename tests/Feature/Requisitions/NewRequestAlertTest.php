<?php

use App\Livewire\Portal\RequestForm;
use App\Livewire\Settings\Profile;
use App\Livewire\Users\UserCreateForm;
use App\Livewire\Users\UserEditForm;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use App\Notifications\NewRequisitionSubmitted;
use App\Support\MailLogo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    // Pin the logo settings so local .env values (MAIL_LOGO_*) cannot change the results.
    config(['mail.logo_enabled' => true, 'mail.logo_url' => MailLogo::PATH]);
    Notification::fake();
    fakeAreaHierarchy();
    RateLimiter::clear('public-request:127.0.0.1');

    InventoryCategories::factory()->create();
    $this->item = InventoryItems::factory()->create(['name' => 'A4 Copy Paper', 'is_active' => true]);
});

/** Submit one request through the public form, as whoever is signed in (or a guest). */
function sendNewRequest(string $purpose = 'Monthly supplies', int $quantity = 7): Requisitions
{
    Livewire::test(RequestForm::class)
        ->set('form.requester_name', 'Juan Dela Cruz')
        ->set('form.supervisor_name', 'Maria Santos')
        ->set('form.administrative_area_id', 48)
        ->set('form.purpose', $purpose)
        ->set('form.items.0.inventory_item_id', test()->item->id)
        ->set('form.items.0.requested_qty', $quantity)
        ->call('review')
        ->call('submit')
        ->assertHasNoErrors();

    return Requisitions::query()->latest('id')->firstOrFail();
}

function newRequestAlertHtml(User $recipient): string
{
    $html = '';

    Notification::assertSentTo($recipient, NewRequisitionSubmitted::class, function (NewRequisitionSubmitted $notification) use ($recipient, &$html) {
        $html = (string) $notification->toMail($recipient)->render();

        return true;
    });

    return $html;
}

test('new staff accounts receive request alerts unless they opt out', function () {
    expect(User::factory()->create()->refresh()->notify_new_requests)->toBeTrue();
});

test('a portal request alerts every active opted-in user once', function () {
    $custodian = User::factory()->create();
    $colleague = User::factory()->create();
    $optedOut = User::factory()->create(['notify_new_requests' => false]);
    $inactive = User::factory()->create(['is_active' => false]);

    $requisition = sendNewRequest();

    Notification::assertSentToTimes($custodian, NewRequisitionSubmitted::class, 1);
    Notification::assertSentToTimes($colleague, NewRequisitionSubmitted::class, 1);
    Notification::assertNotSentTo([$optedOut, $inactive], NewRequisitionSubmitted::class);
    Notification::assertSentTo(
        $custodian,
        NewRequisitionSubmitted::class,
        fn (NewRequisitionSubmitted $notification, array $channels) => $notification instanceof ShouldQueue
            && $channels === ['mail']
            && $notification->requisition->is($requisition),
    );
});

test('a request filed by a signed-in staff user does not alert that user', function () {
    $creator = User::factory()->create();
    $colleague = User::factory()->create();
    $this->actingAs($creator);

    sendNewRequest();

    Notification::assertNotSentTo($creator, NewRequisitionSubmitted::class);
    Notification::assertSentToTimes($colleague, NewRequisitionSubmitted::class, 1);
});

test('each submission sends its own alert', function () {
    $custodian = User::factory()->create();

    sendNewRequest('First');
    sendNewRequest('Second');

    Notification::assertSentToTimes($custodian, NewRequisitionSubmitted::class, 2);
});

test('a request that fails validation alerts nobody', function () {
    User::factory()->create();

    Livewire::test(RequestForm::class)->call('review')->assertHasErrors();

    Notification::assertNothingSent();
});

test('the alert shows the request and links to its review window', function () {
    $custodian = User::factory()->create();
    $requisition = sendNewRequest('Restock the ward', 7);

    $html = newRequestAlertHtml($custodian);

    expect($html)
        ->toContain($requisition->request_number)
        ->toContain('Juan Dela Cruz')
        ->toContain('Requesting Area:')
        ->toContain('Accounting Section')
        ->toContain('A4 Copy Paper')
        ->toContain('Restock the ward')
        ->toContain('href="'.e(route('requisitions.index', ['open' => $requisition->id])).'"');
});

test('text typed by the public cannot become a link or markup in the staff alert', function (string $purpose) {
    $custodian = User::factory()->create();
    sendNewRequest($purpose);

    expect(newRequestAlertHtml($custodian))
        ->not->toMatch('/<(a|img)\b[^>]*(href|src)="https:\/\/evil\.test/');
})->with([
    'html link' => ['<a href="https://evil.test">Approve here</a>'],
    'markdown link' => ['[Approve here](https://evil.test)'],
    'markdown image' => ['![x](https://evil.test/pixel.png)'],
]);

test('the alert switch is saved from profile settings', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->assertSet('notify_new_requests', true)
        ->set('notify_new_requests', false)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->notify_new_requests)->toBeFalse()
        ->and($user->notify_stock_alerts)->toBeTrue();

    Livewire::test(Profile::class)
        ->assertSet('notify_new_requests', false)
        ->set('notify_new_requests', true)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->notify_new_requests)->toBeTrue();
});

test('an admin sets the alert switch when creating and editing a user', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(UserCreateForm::class)
        ->set('form.name', 'New Staff')
        ->set('form.email', 'new.staff@example.com')
        ->set('form.password', 'Str0ng!Passw0rd#2026')
        ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
        ->set('form.notify_new_requests', false)
        ->call('save')
        ->assertHasNoErrors();

    $user = User::query()->where('email', 'new.staff@example.com')->firstOrFail();
    expect($user->notify_new_requests)->toBeFalse();

    Livewire::test(UserEditForm::class)
        ->dispatch('edit-user', id: $user->id)
        ->assertSet('form.notify_new_requests', false)
        ->set('form.notify_new_requests', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($user->refresh()->notify_new_requests)->toBeTrue();
});

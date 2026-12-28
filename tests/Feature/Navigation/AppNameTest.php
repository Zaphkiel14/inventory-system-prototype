<?php

use App\Enums\RequisitionStatus;
use App\Enums\StockStatus;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use App\Notifications\NewRequisitionSubmitted;
use App\Notifications\RequisitionReceived;
use App\Notifications\RequisitionStatusUpdated;
use App\Notifications\StockStatusAlert;
use App\Support\AppName;
use Illuminate\Notifications\AnonymousNotifiable;

const FULL_NAME = 'HOSPITAL OPERATIONS ASSET & RESOURCE DATABASE';

beforeEach(function () {
    // Pin the names so local .env values (APP_NAME, APP_FULL_NAME) cannot change the results.
    config(['app.name' => 'HOARD', 'app.full_name' => FULL_NAME]);
});

/** The visible text of a page or email, with tags removed and whitespace collapsed. */
function visibleText(string $html): string
{
    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES)));
}

function highlightedLetters(): string
{
    return collect(AppName::segments())->where('highlight', true)->pluck('text')->implode('');
}

test('the initials of the full name that spell the short name are highlighted', function (string $name) {
    config(['app.name' => $name]);

    expect(highlightedLetters())->toBe('HOARD')
        ->and(collect(AppName::segments())->pluck('text')->implode(''))->toBe(FULL_NAME);
})->with(['HOARD', 'hoard']);

test('a full name whose initials do not spell the short name is not highlighted', function () {
    config(['app.name' => 'GIMS']);

    expect(AppName::segments())->toBe([['text' => FULL_NAME, 'highlight' => false]]);
});

test('a blank full name falls back to the short name without highlighting', function (?string $full) {
    config(['app.full_name' => $full]);

    expect(AppName::full())->toBe('HOARD')
        ->and(AppName::hasFullName())->toBeFalse()
        ->and(AppName::segments())->toBe([['text' => 'HOARD', 'highlight' => false]]);
})->with(['empty' => '', 'not set' => null]);

test('a staff page title ends with the short name', function () {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();

    $html = $this->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toMatch('~<title>\s*Dashboard - HOARD\s*</title>~');
});

test('the signed-out header shows the short name with the full name below it', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    expect(visibleText($html))->toContain('HOARD')->toContain(FULL_NAME);
});

test('the signed-in header names both in the accessible label and the tooltip', function () {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();

    $html = $this->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('aria-label="'.e('HOARD, '.FULL_NAME).'"')
        ->toContain('data-test="app-full-name"')
        ->and(visibleText($html))->toContain(FULL_NAME);
});

test('without a separate full name no header adds a second name', function (string $route) {
    config(['app.full_name' => '']);
    fakeAreaHierarchy();

    if ($route === 'dashboard') {
        $this->actingAs(User::factory()->create());
    }

    $this->get(route($route))->assertOk()
        ->assertDontSee('data-test="app-full-name"', false)
        ->assertDontSee('aria-label="HOARD', false);
})->with(['signed in' => 'dashboard', 'signed out' => 'login']);

test('markup in the full name is escaped on the page', function (string $route, string $full) {
    config(['app.full_name' => $full]);
    fakeAreaHierarchy();

    if ($route === 'dashboard') {
        $this->actingAs(User::factory()->create());
    }

    $this->get(route($route))->assertOk()
        ->assertDontSee('<img src=x', false)
        ->assertSee('&lt;img src=x', false);
})->with(['signed in' => 'dashboard', 'signed out' => 'login'])->with([
    'not highlighted' => 'Hospital <img src=x onerror=alert(1)>',
    'highlighted' => 'Hospital Operations Asset Resource Database <img src=x onerror=alert(1)>',
]);

test('emails are headed with the short name and signed off with the full name', function (Closure $notification) {
    $html = (string) $notification()
        ->toMail((new AnonymousNotifiable)->route('mail', 'req@gmail.com'))
        ->render();

    preg_match('~<td class="header".*?</td>~s', $html, $header);
    preg_match('~<table class="footer".*?</table>~s', $html, $footer);
    $text = visibleText($html);

    expect(visibleText($header[0] ?? ''))->toBe('HOARD')
        ->and(visibleText($footer[0] ?? ''))->toContain(FULL_NAME)
        ->and($text)->toContain('Thanks, '.FULL_NAME);
})->with([
    'request received' => fn () => new RequisitionReceived(mailRequisition()),
    'request status' => fn () => new RequisitionStatusUpdated(mailRequisition()),
    'new request for staff' => fn () => new NewRequisitionSubmitted(mailRequisition()),
    'stock alert' => function () {
        $item = InventoryItems::factory()->create();
        $item->setAttribute('previous_status', StockStatus::Healthy);
        $item->setAttribute('stock_status', StockStatus::Reorder);
        $item->setAttribute('available_qty', 5);

        return new StockStatusAlert(collect([$item]));
    },
]);

function mailRequisition(): Requisitions
{
    return Requisitions::create([
        'request_number' => 'REQ-NAME-0001',
        'requester_name' => 'Juan Dela Cruz',
        'requester_email' => 'req@gmail.com',
        'status' => RequisitionStatus::Approved,
        'purpose' => 'Monthly supplies',
        'submitted_at' => now(),
    ]);
}

<?php

use App\Livewire\PropertyManagement\RegistrationRequests;
use App\Models\PropertyRegistrationRequests;
use App\Models\User;
use App\Support\IntegrationSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config(['services.pmss.url' => 'https://pmss.test/', 'services.pmss.token' => 'secret-token']);
    Http::preventStrayRequests();
    $this->actingAs(User::factory()->create());
    IntegrationSettings::setRegistrationRequestsVisible(true);
});

it('asks PMSS to send its waiting requests and shows them as they arrive', function () {
    Http::fake(['pmss.test/*' => Http::response(['data' => ['queued' => 2]], 202)]);

    $page = Livewire::test(RegistrationRequests::class)
        ->call('fetchNewRequests')
        ->assertDispatched('toast-show', fn ($event, $params) => str_contains($params['slots']['text'], 'asked to send 2 requests'))
        ->assertSee('Checking for new requests');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://pmss.test/api/v1/registration-requests/send'
        && $request->hasHeader('Authorization', 'Bearer secret-token'));

    PropertyRegistrationRequests::factory()->create(['description' => 'Newly sent laptop']);

    $page->call('checkForArrivals')->assertSee('Newly sent laptop');
});

it('stops checking after a while', function () {
    Http::fake(['pmss.test/*' => Http::response(['data' => ['queued' => 1]], 202)]);
    $page = Livewire::test(RegistrationRequests::class)->call('fetchNewRequests');

    foreach (range(1, 10) as $check) {
        $page->call('checkForArrivals');
    }

    $page->assertSet('arrivalChecksLeft', 0)->assertDontSee('Checking for new requests');
});

it('does not keep checking when PMSS has nothing to send', function () {
    Http::fake(['pmss.test/*' => Http::response(['data' => ['queued' => 0]], 202)]);

    Livewire::test(RegistrationRequests::class)
        ->call('fetchNewRequests')
        ->assertDispatched('toast-show', fn ($event, $params) => str_contains($params['slots']['text'], 'no new requests'))
        ->assertSet('arrivalChecksLeft', 0);
});

it('says the refresh failed when PMSS does not answer properly', function (callable $response) {
    Http::fake(['pmss.test/*' => $response()]);

    Livewire::test(RegistrationRequests::class)
        ->call('fetchNewRequests')
        ->assertOk()
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['heading'] === 'Refresh failed')
        ->assertSet('arrivalChecksLeft', 0);
})->with([
    'unreachable' => [fn () => Http::failedConnection()],
    'refused token' => [fn () => Http::response(['message' => 'Unauthenticated.'], 401)],
    'server error' => [fn () => Http::response('', 500)],
    'no count' => [fn () => Http::response(['ok' => true])],
]);

it('asks to try again later when PMSS is limiting requests', function () {
    Http::fake(['pmss.test/*' => Http::response(['message' => 'Too Many Attempts.'], 429)]);

    Livewire::test(RegistrationRequests::class)
        ->call('fetchNewRequests')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['heading'] === 'Too many tries')
        ->assertSet('arrivalChecksLeft', 0);
});

it('reloads the list without calling PMSS when it is not connected', function () {
    config(['services.pmss.token' => null]);
    Http::fake();
    $page = Livewire::test(RegistrationRequests::class);
    PropertyRegistrationRequests::factory()->create(['description' => 'Already received laptop']);

    $page->call('fetchNewRequests')
        ->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['heading'] === 'PMSS not connected')
        ->assertSee('Already received laptop');

    Http::assertNothingSent();
});

it('limits how often one user can ask PMSS', function () {
    Http::fake(['pmss.test/*' => Http::response(['data' => ['queued' => 0]], 202)]);
    $page = Livewire::test(RegistrationRequests::class);

    foreach (range(1, 6) as $try) {
        $page->call('fetchNewRequests');
    }

    Http::assertSentCount(5);
    $page->assertDispatched('toast-show', fn ($event, $params) => $params['slots']['heading'] === 'Too many tries');
});

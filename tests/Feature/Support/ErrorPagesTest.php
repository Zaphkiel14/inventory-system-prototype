<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('an unknown url shows the custom 404 page with a link home', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('We couldn’t find that page')
        ->assertSee('Error 404')
        ->assertSee('href="'.url('/').'"', false);
});

test('the 404 page also works for guests', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('We couldn’t find that page');
});

test('the 500 page hides the exception when debug is off', function () {
    config(['app.debug' => false]);
    Route::get('/_boom', fn () => throw new RuntimeException('secret database password hunter2'));

    $response = $this->get('/_boom');

    $response->assertStatus(500)
        ->assertSee('Something went wrong on our side')
        ->assertDontSee('hunter2')
        ->assertDontSee('RuntimeException')
        ->assertDontSee('vendor/laravel')
        ->assertDontSee('Stack trace');
});

test('each error status renders its own plain-language page', function (int $status, string $heading) {
    config(['app.debug' => false]);
    Route::get("/_abort-$status", fn () => abort($status));

    $this->get("/_abort-$status")->assertStatus($status)->assertSee($heading, false);
})->with([
    '403' => [403, 'Error 403'],
    '419' => [419, 'Error 419'],
    '503' => [503, 'Error 503'],
]);

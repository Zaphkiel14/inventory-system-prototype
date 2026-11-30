<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

test('a self-registered guest cannot reach staff pages', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Random Visitor',
        'email' => 'visitor@example.com',
        'password' => 'Str0ng!Passw0rd#2026',
        'password_confirmation' => 'Str0ng!Passw0rd#2026',
    ]);

    // Registration should be closed, or an unvetted account should not get staff access.
    $this->get(route('inventory.adjustments'))->assertRedirect();
    $this->get(route('requisitions.issuances'))->assertRedirect();
    $this->get(route('monitoring.audit-logs'))->assertRedirect();
})->skip('Open: public self-registration gives any visitor full staff access (staff routes only require auth, not verified or an invite).');

test('password reset does not reveal whether an email has an account', function () {
    Notification::fake();

    User::factory()->create(['email' => 'known@example.com']);

    $known = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'known@example.com']);
    $unknown = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.com']);

    $known->assertSessionHasNoErrors();
    $unknown->assertSessionHasNoErrors();
    expect($unknown->getSession()->get('status'))->toBe($known->getSession()->get('status'));
})->skip('Open: /forgot-password answers "can\'t find a user" for unknown emails, enabling user enumeration.');

test('pages send basic security headers', function () {
    $response = $this->get('/login');

    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('X-Frame-Options') ?? $response->headers->get('Content-Security-Policy'))->not->toBeNull();
})->skip('Open: no X-Frame-Options / CSP frame-ancestors / nosniff headers, so the app can be framed (clickjacking).');

<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Laravel\Fortify\Fortify;

test('a self-registered guest cannot reach staff pages', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Random Visitor',
        'email' => 'visitor@example.com',
        'password' => 'Str0ng!Passw0rd#2026',
        'password_confirmation' => 'Str0ng!Passw0rd#2026',
    ]);

    expect(User::where('email', 'visitor@example.com')->exists())->toBeFalse();
    $this->assertGuest();
    $this->get(route('inventory.adjustments'))->assertRedirect(route('login'));
    $this->get(route('requisitions.issuances'))->assertRedirect(route('login'));
    $this->get(route('monitoring.audit-logs'))->assertRedirect(route('login'));
});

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

test('a client cannot supply the verified-user marker of the login pipeline', function () {
    $user = User::factory()->create();
    $marker = 'auth.verified_login_user';

    $this->withHeader($marker, (string) $user->id)
        ->withUnencryptedCookie($marker, (string) $user->id)
        ->post(route('login.store', [$marker => $user->id]), [
            'email' => $user->email,
            'password' => 'wrong-password',
            $marker => $user->id,
            'auth' => ['verified_login_user' => $user->id],
        ])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('every failed credential check is hashed and padded again, never remembered', function (Closure $credentials) {
    Sleep::fake();
    $request = Request::create('/login', 'POST', $credentials());
    $authenticate = Fortify::$authenticateUsingCallback;

    expect($authenticate($request))->toBeNull()
        ->and($authenticate($request))->toBeNull()
        ->and($request->attributes->has('auth.verified_login_user'))->toBeFalse();

    Sleep::assertSleptTimes(2);
})->with([
    'unknown email' => [fn () => ['email' => 'nobody@example.com', 'password' => 'password']],
    'wrong password' => [fn () => ['email' => User::factory()->create()->email, 'password' => 'wrong-password']],
    'inactive account' => [fn () => ['email' => User::factory()->inactive()->create()->email, 'password' => 'password']],
]);

test('reusing the verified user does not skip the two factor challenge', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

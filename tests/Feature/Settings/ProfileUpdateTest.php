<?php

use App\Livewire\Settings\Profile;
use App\Models\User;
use Livewire\Livewire;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get('/settings/profile')->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(Profile::class)
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->set('current_password', 'password')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email is stored in lowercase so the user can still log in', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('name', 'Test User')
        ->set('email', 'Test@Example.com')
        ->set('current_password', 'password')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->email)->toEqual('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs(User::factory()->create());

    Livewire::test(Profile::class)
        ->set('name', 'Test User')
        ->set('email', 'Taken@Example.com')
        ->call('updateProfileInformation')
        ->assertHasErrors(['email']);
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test(Profile::class)
        ->set('name', 'Test User')
        ->set('email', $user->email)
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('stock alert emails are enabled by default for a new user', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    expect($user->refresh()->notify_stock_alerts)->toBeTrue();

    Livewire::test(Profile::class)
        ->assertSet('notify_stock_alerts', true);
});

test('stock alert emails can be turned off and back on', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('notify_stock_alerts', false)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->notify_stock_alerts)->toBeFalse();

    Livewire::test(Profile::class)
        ->assertSet('notify_stock_alerts', false)
        ->set('notify_stock_alerts', true)
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->notify_stock_alerts)->toBeTrue();
});

test('changing the email needs the correct current password', function (string $currentPassword) {
    $user = User::factory()->create(['email' => 'original@example.com']);

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('email', 'new@example.com')
        ->set('current_password', $currentPassword)
        ->call('updateProfileInformation')
        ->assertHasErrors(['current_password'])
        ->assertSet('current_password', '');

    expect($user->refresh()->email)->toBe('original@example.com');
})->with([
    'wrong password' => 'wrong-password',
    'missing password' => '',
]);

test('changing only the name needs no current password', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('name', 'Renamed User')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->name)->toBe('Renamed User');
});

test('the current password is cleared after a successful save', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('email', 'new@example.com')
        ->set('current_password', 'password')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertSet('current_password', '');

    expect($user->refresh()->email)->toBe('new@example.com');
});

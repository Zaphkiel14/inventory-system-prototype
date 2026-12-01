<?php

use App\Models\User;

test('the registration screen is not available', function () {
    $this->get('/register')->assertNotFound();
});

test('posting to the registration endpoint does not create a user', function () {
    $response = $this->post('/register', [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect($response->status())->toBeIn([404, 405]);
    expect(User::where('email', 'test@example.com')->exists())->toBeFalse();
    $this->assertGuest();
});

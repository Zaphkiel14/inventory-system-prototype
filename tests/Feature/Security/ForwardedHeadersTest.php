<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

// No proxy is trusted, so whatever a client puts in X-Forwarded-* is ignored.

test('forged forwarded headers do not change the host in the password reset link', function () {
    Notification::fake();
    $user = User::factory()->create();
    $appUrl = route('password.request');

    $this->withHeaders([
        'X-Forwarded-Host' => 'evil.example',
        'X-Forwarded-Proto' => 'https',
        'X-Forwarded-Port' => '8443',
    ])->post($appUrl, ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, $appUrl) {
        $link = $notification->toMail($user)->actionUrl;

        expect(parse_url($link, PHP_URL_SCHEME))->toBe(parse_url($appUrl, PHP_URL_SCHEME))
            ->and(parse_url($link, PHP_URL_HOST))->toBe(parse_url($appUrl, PHP_URL_HOST))
            ->and(parse_url($link, PHP_URL_PORT))->toBe(parse_url($appUrl, PHP_URL_PORT));

        return true;
    });
});

test('a different X-Forwarded-For on every attempt does not get past the sign-in limit', function () {
    $user = User::factory()->create();
    $attempt = fn (int $number) => $this
        ->withHeader('X-Forwarded-For', "203.0.113.{$number}")
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    foreach (range(1, 5) as $number) {
        $attempt($number)->assertSessionHasErrors('email');
    }

    $attempt(6)->assertTooManyRequests();
});

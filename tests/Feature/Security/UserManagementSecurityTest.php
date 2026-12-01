<?php

use App\Livewire\Settings\Profile;
use App\Livewire\Users\UserCreateForm;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * Sends one real Livewire /update request for the first component snapshot on the page,
 * so the persistent route middleware (can:, EnsureUserIsActive) runs as it does in a browser.
 * Livewire's fetch sends Accept: *\/*; pass application/json to mimic a crafted request.
 *
 * @param  array<string, mixed>  $updates
 */
function livewireUpdateFromPage(string $html, array $updates, string $accept = '*/*'): TestResponse
{
    preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);

    expect($matches)->not->toBeEmpty();

    return test()->json('POST', route('default-livewire.update'), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
            'updates' => $updates,
            'calls' => [],
        ]],
    ], ['X-Livewire' => '1', 'Accept' => $accept]);
}

describe('stale sessions and open pages', function () {
    it('stops a demoted admin from re-rendering an already-open Users page', function () {
        User::factory()->admin()->create();
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'hidden.staff@example.com']);

        $html = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])->get(route('users.index'))->assertOk()->getContent();

        $admin->forceFill(['is_admin' => false])->save();

        $response = livewireUpdateFromPage($html, ['search' => 'hidden']);

        $response->assertForbidden();
        expect($response->getContent())->not->toContain('hidden.staff@example.com');
    });

    it('signs out a deactivated user on their next Livewire request', function () {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();

        $user->forceFill(['is_active' => false])->save();

        livewireUpdateFromPage($html, ['name' => 'Still here']);

        $this->assertGuest();
        expect($user->refresh()->name)->not->toBe('Still here');
    });

    it('lets a remember-me cookie sign in an active user but not a deactivated one', function (bool $isActive) {
        $user = User::factory()->create(['is_active' => $isActive]);
        $user->setRememberToken('stale-remember-token');
        $user->save();

        $guard = Auth::guard('web');
        $cookie = $user->id.'|stale-remember-token|'.$guard->hashPasswordForCookie($user->getAuthPassword());

        $response = $this->withCookie($guard->getRecallerName(), $cookie)->get(route('dashboard'));

        if ($isActive) {
            $response->assertOk();
            $this->assertAuthenticatedAs($user);
        } else {
            $response->assertRedirect(route('login'));
            $this->assertGuest();
        }
    })->with(['active' => true, 'inactive' => false]);

    it('signs out other sessions when an admin resets the password', function () {
        User::factory()->create(['email' => 'reset.me@example.com']);

        $this->post(route('login.store'), ['email' => 'reset.me@example.com', 'password' => 'password'])
            ->assertRedirect();

        User::where('email', 'reset.me@example.com')->first()
            ->forceFill(['password' => Hash::make('a-new-password')])->save();

        Auth::forgetGuards();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    });

    it('does not let a user deactivated mid 2FA challenge reach staff pages', function () {
        $user = User::factory()->withTwoFactor()->create(['email' => 'twofa@example.com']);

        $this->post(route('login.store'), ['email' => 'twofa@example.com', 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $user->forceFill(['is_active' => false])->save();

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    });

    it('signs out a stale session on its next Livewire request before any action can refresh its password hash', function () {
        $admin = User::factory()->admin()->create(['email' => 'stale.admin@example.com']);
        User::factory()->admin()->create();

        $this->post(route('login.store'), ['email' => 'stale.admin@example.com', 'password' => 'password'])
            ->assertRedirect();

        $html = $this->withSession(['auth.password_confirmed_at' => time()])->get(route('users.index'))->assertOk()->getContent();

        $admin->forceFill(['password' => Hash::make('changed-elsewhere')])->save();
        Auth::forgetGuards();

        $response = livewireUpdateFromPage($html, ['search' => 'stale']);

        expect($response->status())->not->toBe(200);
        Auth::forgetGuards();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    });

    it('asks an admin to re-confirm their password before opening the user editor', function () {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('users.index'))->assertRedirect(route('password.confirm'));
    });

    it('blocks actions from an open Users page once the password confirmation lapses', function (string $accept) {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $html = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('users.index'))->assertOk()->getContent();

        $this->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 60]);

        expect(livewireUpdateFromPage($html, ['search' => 'x'], $accept)->status())->not->toBe(200);
    })->with(['browser fetch' => '*/*']);

    it('blocks a crafted JSON-accepting Livewire request once the password confirmation lapses', function () {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $html = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('users.index'))->assertOk()->getContent();

        $this->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 60]);

        expect(livewireUpdateFromPage($html, ['search' => 'x'], 'application/json')->status())->not->toBe(200);
    });

    it('blocks Livewire requests from an open Security settings page once the password confirmation lapses', function (string $accept) {
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))->assertOk()->getContent();

        $this->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 60]);

        expect(livewireUpdateFromPage($html, [], $accept)->status())->not->toBe(200);
    })->with(['browser fetch' => '*/*', 'crafted JSON' => 'application/json']);
});

describe('registration', function () {
    it('has no registration endpoint for any method', function (string $method) {
        $this->call($method, '/register', [
            'name' => 'Intruder',
            'email' => 'intruder@example.com',
            'password' => 'Str0ng!Passw0rd#2026',
            'password_confirmation' => 'Str0ng!Passw0rd#2026',
        ])->assertNotFound();

        expect(User::where('email', 'intruder@example.com')->exists())->toBeFalse();
    })->with(['GET', 'POST', 'PUT']);
});

describe('account enumeration', function () {
    it('gives the same login error for an unknown, a wrong-password and an inactive account', function () {
        User::factory()->create(['email' => 'active@example.com']);
        User::factory()->inactive()->create(['email' => 'inactive@example.com']);

        $errorFor = fn (string $email, string $password): string => $this->from(route('login'))
            ->post(route('login.store'), ['email' => $email, 'password' => $password])
            ->assertSessionHasErrors('email')
            ->getSession()->get('errors')->getBag('default')->first('email');

        $unknown = $errorFor('nobody@example.com', 'password');

        expect($errorFor('active@example.com', 'wrong-password'))->toBe($unknown)
            ->and($errorFor('inactive@example.com', 'password'))->toBe($unknown);
    });

    it('takes about as long to reject an unknown email as a wrong password', function () {
        config(['hashing.bcrypt.rounds' => 12]);
        Hash::forgetDrivers();

        User::factory()->create([
            'email' => 'timing@example.com',
            'password' => Hash::make('correct-horse'),
        ]);

        $time = function (string $email): float {
            $start = hrtime(true);
            $this->post(route('login.store'), ['email' => $email, 'password' => 'wrong-password']);

            return (hrtime(true) - $start) / 1e6;
        };

        $knownMs = $time('timing@example.com');
        $unknownMs = $time('nobody-'.uniqid().'@example.com');

        expect($unknownMs)->toBeGreaterThan($knownMs * 0.5);
    });
});

describe('email identity', function () {
    it('stores admin-entered emails in lowercase so the account can sign in', function () {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(UserCreateForm::class)
            ->set('form.name', 'Mixed Case')
            ->set('form.email', 'Mixed.Case@Example.com')
            ->set('form.password', 'Str0ng!Passw0rd#2026')
            ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
            ->call('save')
            ->assertHasNoErrors();

        expect(User::where('email', 'mixed.case@example.com')->exists())->toBeTrue();
    });

    it('rejects an admin-created email that differs from an existing one only by case', function () {
        $admin = User::factory()->admin()->create(['email' => 'boss@example.com']);

        Livewire::actingAs($admin)->test(UserCreateForm::class)
            ->set('form.name', 'Look-alike')
            ->set('form.email', 'BOSS@example.com')
            ->set('form.password', 'Str0ng!Passw0rd#2026')
            ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
            ->call('save')
            ->assertHasErrors('form.email');

        expect(User::count())->toBe(1);
    });

    it('requires the current password before a user changes their sign-in email', function () {
        Notification::fake();

        $user = User::factory()->create(['email' => 'victim@example.com']);

        Livewire::actingAs($user)->test(Profile::class)
            ->set('name', $user->name)
            ->set('email', 'attacker@example.com')
            ->call('updateProfileInformation');

        expect($user->refresh()->email)->toBe('victim@example.com');
    });
});

describe('seeded credentials', function () {
    it('does not hard-code the seeded admin password', function () {
        $seeder = file_get_contents(database_path('seeders/DatabaseSeeder.php'));

        expect($seeder)->not->toMatch("/Hash::make\\(\\s*'[^']+'\\s*\\)/");
    });

    it('refuses to seed an admin in production without credentials from the environment', function (?string $email, ?string $password) {
        config(['admin.email' => $email, 'admin.password' => $password]);
        $this->app['env'] = 'production';

        expect(fn () => app(DatabaseSeeder::class)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'ADMIN_EMAIL');
        expect(User::count())->toBe(0);
    })->with([
        'no email' => [null, 'Some-Long-Prod-Secret-1'],
        'no password' => ['ops@example.com', null],
        'blank password' => ['ops@example.com', ''],
    ]);
});

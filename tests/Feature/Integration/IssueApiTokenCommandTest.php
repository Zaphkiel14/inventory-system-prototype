<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;

it('creates a service user and a token with the given abilities', function () {
    $this->artisan('ims:issue-api-token', ['name' => 'PMSS', '--abilities' => ['ict-properties:read', 'registration-requests:create']])
        ->assertSuccessful();

    $user = User::query()->where('email', 'pmss@service.invalid')->sole();
    $token = PersonalAccessToken::query()->sole();

    expect($user->is_admin)->toBeFalse()->and($user->is_active)->toBeTrue()
        ->and($token->tokenable_id)->toBe($user->id)
        ->and($token->abilities)->toBe(['ict-properties:read', 'registration-requests:create']);
});

it('prints a token that works against the API with only its abilities', function () {
    Artisan::call('ims:issue-api-token', ['name' => 'pmss', '--abilities' => ['ict-properties:read']]);
    $lines = array_values(array_filter(array_map('trim', explode("\n", Artisan::output()))));
    $bearer = end($lines);

    $this->withToken($bearer)->getJson('/api/v1/ict-items')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($bearer)->postJson('/api/v1/property-registration-requests', [])->assertForbidden();
});
it('accepts comma-separated abilities and reuses the service user', function () {
    $this->artisan('ims:issue-api-token', ['name' => 'pmss', '--abilities' => ['ict-properties:read,registration-requests:create']])->assertSuccessful();
    $this->artisan('ims:issue-api-token', ['name' => 'pmss', '--abilities' => ['ict-properties:read']])->assertSuccessful();

    expect(User::where('email', 'pmss@service.invalid')->count())->toBe(1)
        ->and(PersonalAccessToken::count())->toBe(2);
});

it('fails for unknown or missing abilities and creates nothing', function (array $options) {
    $this->artisan('ims:issue-api-token', ['name' => 'pmss', ...$options])->assertFailed();

    expect(User::where('email', 'pmss@service.invalid')->exists())->toBeFalse()->and(PersonalAccessToken::count())->toBe(0);
})->with([
    'unknown' => [['--abilities' => ['admin:everything']]],
    'one unknown among valid' => [['--abilities' => ['ict-properties:read', 'nope']]],
    'none' => [[]],
]);

it('fails when the service user is inactive', function () {
    User::factory()->inactive()->create(['email' => 'pmss@service.invalid']);

    $this->artisan('ims:issue-api-token', ['name' => 'pmss', '--abilities' => ['ict-properties:read']])->assertFailed();

    expect(PersonalAccessToken::count())->toBe(0);
});

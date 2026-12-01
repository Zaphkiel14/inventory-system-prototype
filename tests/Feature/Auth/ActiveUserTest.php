<?php

use App\Livewire\Configurations\StorageLocationForm;
use App\Models\StorageLocations;
use App\Models\User;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;

use function Livewire\invade;

test('an inactive user cannot log in', function () {
    $user = User::factory()->inactive()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('a signed-in user who is deactivated is logged out on the next request', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('a deactivated user cannot run an action from an already-open page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $snapshot = invade(Livewire::test(StorageLocationForm::class))->lastState->getSnapshot();

    $user->forceFill(['is_active' => false])->save();

    $response = $this->withHeaders(['X-Livewire' => 'true'])->postJson(route('default-livewire.update'), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => ['form.name' => 'Cabinet Z', 'form.type' => 'Cabinet'],
            'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
        ]],
    ]);

    $response->assertRedirect(route('login'));
    $this->assertGuest();
    expect(StorageLocations::where('name', 'Cabinet Z')->exists())->toBeFalse();
});

test('passkey login is refused for an inactive user and allowed for an active one', function (bool $isActive) {
    $passkeyModel = Passkeys::passkeyModel();
    $passkey = (new $passkeyModel)->setRelation(
        'user',
        User::factory()->state(['is_active' => $isActive])->create(),
    );

    expect(Passkeys::allowsLogin(request(), $passkey))->toBe($isActive);
})->with([
    'active' => true,
    'inactive' => false,
]);

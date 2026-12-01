<?php

use App\Enums\OnboardingStep;
use App\Livewire\Onboarding\Checklist;
use App\Livewire\Onboarding\Tour;
use App\Livewire\PublicPortal;
use App\Livewire\Settings\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;

/**
 * The decoded snapshot of the named component on a rendered page.
 *
 * @return array<string, mixed>
 */
function onboardingSnapshotFromPage(string $html, string $component): array
{
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    foreach ($matches[1] as $encoded) {
        $snapshot = json_decode(html_entity_decode($encoded, ENT_QUOTES), true);

        if (($snapshot['memo']['name'] ?? null) === $component) {
            return $snapshot;
        }
    }

    throw new RuntimeException("No {$component} snapshot on the page.");
}

/**
 * Send one real Livewire /update request with the given snapshot and method calls,
 * as a crafted browser request would.
 *
 * @param  array<string, mixed>  $snapshot
 * @param  list<array{method: string, params: list<mixed>}>  $calls
 */
function onboardingLivewireRequest(array $snapshot, array $calls): TestResponse
{
    return test()->json('POST', route('default-livewire.update'), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => $calls,
        ]],
    ], ['X-Livewire' => '1']);
}

describe('the locked tour step', function () {
    it('rejects a client that rewrites the step to one it was not given', function () {
        $user = User::factory()->needsOnboarding()->create();

        expect(fn () => Livewire::actingAs($user)
            ->test(Tour::class, ['step' => OnboardingStep::Categories->value])
            ->set('step', OnboardingStep::Monitoring->value))
            ->toThrow(CannotUpdateLockedPropertyException::class);

        expect($user->fresh()->onboarding_progress)->toBeNull();
    });

    it('rejects a tampered snapshot that points a non-admin at the users step', function () {
        $staff = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($staff)
            ->get(route('onboarding.tour', OnboardingStep::Monitoring->value))
            ->assertOk()
            ->getContent();

        $snapshot = onboardingSnapshotFromPage($html, 'onboarding.tour');
        $snapshot['data']['step'] = OnboardingStep::Users->value;

        $this->withoutExceptionHandling();

        expect(fn () => onboardingLivewireRequest($snapshot, [['method' => 'complete', 'params' => [], 'metadata' => []]]))
            ->toThrow(CorruptComponentPayloadException::class);

        $staff->refresh();
        expect($staff->onboarding_progress)->toBeNull()
            ->and($staff->onboarding_completed_at)->toBeNull();
    });

    it('ignores extra arguments to complete() and records only the server-held step', function () {
        $user = User::factory()->needsOnboarding()->create();

        Livewire::actingAs($user)
            ->test(Tour::class, ['step' => OnboardingStep::Categories->value])
            ->call('complete', OnboardingStep::Users->value, ['injected-key'])
            ->assertRedirect(route('onboarding.tour', OnboardingStep::Suppliers->value));

        expect($user->fresh()->onboarding_progress)->toBe([OnboardingStep::Categories->value]);
    });

    it('does not expose the user model helpers as callable Livewire actions', function (string $component, array $params, string $method) {
        $user = User::factory()->needsOnboarding()->create();

        expect(fn () => Livewire::actingAs($user)->test($component, $params)->call($method, 'anything'))
            ->toThrow(Exception::class, "Public method [{$method}] not found");

        expect($user->fresh()->onboarding_progress)->toBeNull();
    })->with([
        'tour: mark a step viewed' => [Tour::class, ['step' => 'categories'], 'markOnboardingStepViewed'],
        'tour: private step lookup' => [Tour::class, ['step' => 'categories'], 'nextStep'],
        'checklist: private user lookup' => [Checklist::class, [], 'user'],
    ]);
});

describe('mass assignment of onboarding state', function () {
    it('keeps the onboarding columns out of mass assignment', function () {
        expect(fn () => (new User)->fill([
            'name' => 'Someone',
            'onboarding_progress' => ['categories'],
            'onboarding_completed_at' => now(),
            'onboarding_dismissed_at' => now(),
        ]))->toThrow(MassAssignmentException::class, 'onboarding_progress, onboarding_completed_at, onboarding_dismissed_at');
    });

    it('cannot set onboarding state through the profile form', function () {
        $user = User::factory()->needsOnboarding()->create();

        $page = Livewire::actingAs($user)->test(Profile::class);

        expect(fn () => $page->set('onboarding_completed_at', now()->toDateTimeString()))
            ->toThrow(Exception::class, 'Public property [$onboarding_completed_at] not found');

        $page->set('name', 'Renamed User')->call('updateProfileInformation')->assertHasNoErrors();

        $user->refresh();
        expect($user->name)->toBe('Renamed User')
            ->and($user->needsOnboarding())->toBeTrue()
            ->and($user->onboarding_progress)->toBeNull();
    });

    it('lets replay touch only the signed-in user', function (string $component, string $method) {
        $other = User::factory()->create(['onboarding_progress' => ['categories']]);
        $completedAt = $other->onboarding_completed_at;
        $user = User::factory()->create();

        Livewire::actingAs($user)->test($component)->call($method, $other->id);

        expect($user->fresh()->needsOnboarding())->toBeTrue();

        $other->refresh();
        expect($other->onboarding_progress)->toBe(['categories'])
            ->and($other->onboarding_completed_at?->toDateTimeString())->toBe($completedAt?->toDateTimeString());
    })->with([
        'checklist' => [Checklist::class, 'replay'],
        'settings' => [Profile::class, 'replayOnboarding'],
    ]);
});

describe('the admin-only users step', function () {
    it('is not found for a non-admin, whatever case the step is typed in', function (string $step) {
        $staff = User::factory()->create();
        $realUser = User::factory()->create(['email' => 'real.colleague@example.com']);

        $response = $this->actingAs($staff)->get('/onboarding/tour/'.$step);

        $response->assertNotFound();
        expect($response->getContent())->not->toContain($realUser->email)
            ->not->toContain('admin@example.test');
    })->with(['users', 'Users', 'USERS', 'users%20', 'users/']);

    it('does not show the users step to a deactivated admin', function () {
        $admin = User::factory()->admin()->create(['is_active' => false]);

        $response = $this->actingAs($admin)->get(route('onboarding.tour', OnboardingStep::Users->value));

        expect($response->status())->not->toBe(200);
    });

    it('shows an admin only demo users, never real accounts', function () {
        $admin = User::factory()->admin()->create();
        $realUser = User::factory()->create(['email' => 'real.colleague@example.com']);

        $this->actingAs($admin)->get(route('onboarding.tour', OnboardingStep::Users->value))
            ->assertOk()
            ->assertSee('admin@example.test')
            ->assertDontSee($realUser->email);
    });
});

describe('redirects', function () {
    it('auto-starts at a fixed internal step, ignoring any redirect target in the request or session', function () {
        $user = User::factory()->needsOnboarding()->create();

        $this->actingAs($user)
            ->withSession(['url.intended' => 'https://evil.test/phish'])
            ->get(route('dashboard', ['redirect' => 'https://evil.test', 'return_to' => '//evil.test', 'next' => 'https://evil.test']))
            ->assertRedirect(route('onboarding.tour', OnboardingStep::Categories->value));
    });

    it('never loops between the dashboard and the tour', function () {
        $user = User::factory()->needsOnboarding()->create();

        // The tour itself never bounces a user who still needs onboarding.
        $this->actingAs($user)->get(route('onboarding.tour', OnboardingStep::Categories->value))->assertOk();

        // Skip lands on the dashboard, which then stays put.
        Livewire::actingAs($user)
            ->test(Tour::class, ['step' => OnboardingStep::Categories->value])
            ->call('skip')
            ->assertRedirect(route('dashboard'));

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    });

    it('sends finishing users to the dashboard, which stays put', function () {
        $staff = User::factory()->needsOnboarding()->create();

        Livewire::actingAs($staff)
            ->test(Tour::class, ['step' => OnboardingStep::Monitoring->value])
            ->call('complete')
            ->assertRedirect(route('dashboard'));

        $this->actingAs($staff->fresh())->get(route('dashboard'))->assertOk();
    });

    it('keeps every tour redirect on the app host', function () {
        $user = User::factory()->needsOnboarding()->create();
        $appHost = parse_url(config('app.url'), PHP_URL_HOST);

        foreach (OnboardingStep::visibleTo($user) as $step) {
            $target = Livewire::actingAs($user)->test(Tour::class, ['step' => $step->value])->call('complete')->effects['redirect'] ?? null;

            expect(parse_url((string) $target, PHP_URL_HOST))->toBe($appHost);
        }
    });

    it('turns guests away from the tour actions', function () {
        $user = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($user)
            ->get(route('onboarding.tour', OnboardingStep::Categories->value))
            ->assertOk()
            ->getContent();

        $snapshot = onboardingSnapshotFromPage($html, 'onboarding.tour');

        auth()->logout();

        $response = onboardingLivewireRequest($snapshot, [['method' => 'skip', 'params' => [], 'metadata' => []]]);

        $response->assertUnauthorized();
        expect($user->fresh()->onboarding_dismissed_at)->toBeNull();
    });
});

describe('the guest portal tour', function () {
    it('renders static tour copy only, never data from the areas API', function () {
        $payload = '<img src=x onerror=console.log(1)>';

        config(['services.administrative_areas.url' => 'https://areas.test/api/administrative-areas']);
        Http::preventStrayRequests();
        Http::fake([
            'areas.test/*' => Http::response([
                'status' => 200,
                'data' => [
                    ['id' => 1, 'name' => $payload, 'abbreviation' => 'X', 'type' => 'office', 'parent_id' => null],
                ],
            ]),
        ]);

        $html = $this->get(route('home'))->assertOk()->getContent();

        preg_match('/x-data="onboardingTour\((.*?)\)"\s/s', $html, $matches);
        expect($matches)->not->toBeEmpty();

        $config = html_entity_decode($matches[1], ENT_QUOTES);

        expect($config)->not->toContain('onerror')
            ->not->toContain('completeOnFinish')
            ->toContain('portal-tour-done');

        expect($html)->not->toContain($payload);
    });

    it('gives the portal no complete() action a tour could call', function () {
        fakeAreaHierarchy();

        expect(method_exists(PublicPortal::class, 'complete'))->toBeFalse();
    });

    it('writes nothing for a guest who loads and replays the portal', function () {
        fakeAreaHierarchy();

        $tables = ['requisitions', 'requisition_items', 'users', 'audit_logs', 'jobs'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        $this->get(route('home'))->assertOk();
        $this->get(route('home'))->assertOk();

        $after = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        expect($after->all())->toBe($before->all());
    });
});

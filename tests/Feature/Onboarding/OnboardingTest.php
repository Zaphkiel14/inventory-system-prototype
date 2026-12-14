<?php

use App\Enums\OnboardingStep;
use App\Livewire\Dashboard;
use App\Livewire\Onboarding\Checklist;
use App\Livewire\Onboarding\Tour;
use App\Livewire\Settings\Profile;
use App\Livewire\Users\UserCreateForm;
use App\Models\User;
use App\Support\Onboarding\DemoScenario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/**
 * The step keys a user sees, in tour order: every step except Users for a
 * non-admin.
 *
 * @return list<string>
 */
function tourStepKeys(bool $admin): array
{
    return collect(OnboardingStep::cases())
        ->reject(fn (OnboardingStep $step) => ! $admin && $step === OnboardingStep::Users)
        ->map(fn (OnboardingStep $step) => $step->value)
        ->values()
        ->all();
}

/**
 * The keys of the laravel-onboard steps a user gets, in order.
 *
 * @return list<string>
 */
function onboardStepKeys(User $user): array
{
    return $user->onboarding()->steps()->map(fn ($step) => $step->key)->values()->all();
}

/**
 * The tour's enabled Back link, or null when it is absent or disabled.
 */
function enabledBackLink(string $html): ?DOMElement
{
    $document = new DOMDocument;
    @$document->loadHTML($html);

    foreach ((new DOMXPath($document))->query('//*[@data-test="onboarding-previous"]') as $element) {
        $disabled = $element->hasAttribute('disabled')
            || $element->getAttribute('aria-disabled') === 'true'
            || ! $element->hasAttribute('href');

        if (! $disabled) {
            return $element;
        }
    }

    return null;
}

test('a user who needs onboarding is sent from the dashboard to the first tour step', function () {
    $user = User::factory()->needsOnboarding()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding.tour', OnboardingStep::cases()[0]));
});

test('a user invited through user management still needs onboarding', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test(UserCreateForm::class)
        ->set('form.name', 'New Staff')
        ->set('form.email', 'new.staff@example.com')
        ->set('form.password', 'Str0ng!Passw0rd#2026')
        ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
        ->call('save')
        ->assertHasNoErrors();

    $invited = User::where('email', 'new.staff@example.com')->firstOrFail();

    expect($invited->needsOnboarding())->toBeTrue();

    $this->actingAs($invited)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding.tour', OnboardingStep::Categories));
});

test('the data migration marks only users who never finished or dismissed the tour', function () {
    $this->travelTo('2026-12-01 09:00:00');
    $pending = User::factory()->needsOnboarding()->create(['onboarding_progress' => ['categories']]);
    $dismissed = User::factory()->needsOnboarding()->create(['onboarding_dismissed_at' => '2026-11-20 10:00:00']);
    $completed = User::factory()->needsOnboarding()->create(['onboarding_completed_at' => '2026-11-25 10:00:00']);

    (require database_path('migrations/2026_12_01_145735_mark_existing_users_as_onboarded.php'))->up();

    expect($pending->fresh())
        ->onboarding_completed_at->toDateTimeString()->toBe('2026-12-01 09:00:00')
        ->onboarding_dismissed_at->toBeNull()
        ->needsOnboarding()->toBeFalse()
        ->and($dismissed->fresh())
        ->onboarding_completed_at->toBeNull()
        ->onboarding_dismissed_at->toDateTimeString()->toBe('2026-11-20 10:00:00')
        ->and($completed->fresh())
        ->onboarding_completed_at->toDateTimeString()->toBe('2026-11-25 10:00:00');
});

test('seeded users skip the tour', function () {
    config()->set('admin.email', 'boss@example.com');
    config()->set('admin.password', 'Configured!Passw0rd');

    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBeGreaterThan(0)
        ->and(User::all()->filter->needsOnboarding())->toBeEmpty();
});

test('the auto-start always goes to the first step, even with steps already viewed', function () {
    $user = User::factory()->needsOnboarding()->create([
        'onboarding_progress' => ['categories', 'suppliers', 'storage-locations'],
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding.tour', OnboardingStep::Categories));
});

test('a Livewire update on an open dashboard does not trigger the auto-start', function () {
    $user = User::factory()->create();
    $dashboard = Livewire::actingAs($user)->test(Dashboard::class)->assertNoRedirect();

    $user->resetOnboarding();

    $dashboard->call('$refresh')->assertNoRedirect();
});

test('a user who already opened the tour this session can return to the dashboard', function () {
    $user = User::factory()->needsOnboarding()->create();
    $this->actingAs($user)->get(route('onboarding.tour', OnboardingStep::Categories))->assertOk();

    $this->get(route('dashboard'))->assertOk();

    expect($user->fresh()->needsOnboarding())->toBeTrue();
});

test('after replaying the tour and opening the real page, the dashboard does not send the user back', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(Checklist::class)
        ->call('replay')
        ->assertRedirect(route('onboarding.tour', OnboardingStep::Categories));
    $this->get(route('onboarding.tour', OnboardingStep::Categories))->assertOk();
    $this->get(route(OnboardingStep::Categories->realRoute()))->assertOk();

    $this->get(route('dashboard'))->assertOk();
});

test('a user who finished or skipped onboarding stays on the dashboard', function (array $state) {
    $user = User::factory()->needsOnboarding()->create($state);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();
})->with([
    'completed' => [['onboarding_completed_at' => '2026-11-30 08:00:00']],
    'dismissed' => [['onboarding_dismissed_at' => '2026-11-30 08:00:00']],
]);

test('completing a step records it and moves to the next step', function () {
    $user = User::factory()->needsOnboarding()->create();
    [$first, $second] = tourStepKeys(admin: false);

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => $first])
        ->call('complete')
        ->assertRedirect(route('onboarding.tour', $second));

    $user->refresh();
    expect($user->onboarding_progress)->toContain($first)
        ->and($user->onboarding_completed_at)->toBeNull()
        ->and($user->needsOnboarding())->toBeTrue();
});

test('completing the last visible step finishes onboarding', function (bool $admin, string $lastStep) {
    $steps = tourStepKeys($admin);
    $user = User::factory()->needsOnboarding()->create([
        'is_admin' => $admin,
        'onboarding_progress' => array_slice($steps, 0, -1),
    ]);

    expect(end($steps))->toBe($lastStep);

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => $lastStep])
        ->call('complete')
        ->assertRedirect(route('dashboard'));

    $user->refresh();
    expect($user->onboarding_completed_at)->not->toBeNull()
        ->and($user->onboarding()->finished())->toBeTrue()
        ->and($user->needsOnboarding())->toBeFalse();
})->with([
    'non-admin ends on audit logs' => [false, 'audit-logs'],
    'admin ends on users' => [true, 'users'],
]);

test('the tour has 19 steps for an admin and 18 for a non-admin, with the six monitoring steps before users', function () {
    $monitoringSteps = [
        'stock-monitoring', 'expiration-monitoring', 'transaction-history',
        'stock-reconciliation', 'reports', 'audit-logs',
    ];

    expect(tourStepKeys(admin: true))->toHaveCount(19)
        ->and(array_slice(tourStepKeys(admin: true), -7))->toBe([...$monitoringSteps, 'users'])
        ->and(tourStepKeys(admin: false))->toHaveCount(18)
        ->and(array_slice(tourStepKeys(admin: false), -6))->toBe($monitoringSteps)
        ->and(onboardStepKeys(User::factory()->admin()->create()))->toBe(tourStepKeys(admin: true));
});

test('an admin moves from audit logs to the users step', function () {
    $user = User::factory()->admin()->needsOnboarding()->create();

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'audit-logs'])
        ->call('complete')
        ->assertRedirect(route('onboarding.tour', 'users'));

    expect($user->fresh()->onboarding_completed_at)->toBeNull();
});

test('skipping dismisses onboarding and returns to the dashboard', function () {
    $user = User::factory()->needsOnboarding()->create();

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'receiving'])
        ->call('skip')
        ->assertRedirect(route('dashboard'));

    $user->refresh();
    expect($user->onboarding_dismissed_at)->not->toBeNull()
        ->and($user->onboarding_completed_at)->toBeNull()
        ->and($user->needsOnboarding())->toBeFalse();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

test('replaying onboarding clears the progress and restarts the tour', function (string $component, string $method, array $state) {
    $user = User::factory()->needsOnboarding()->create([
        'onboarding_progress' => ['categories', 'suppliers'],
        ...$state,
    ]);

    Livewire::actingAs($user)->test($component)->call($method);

    $user->refresh();
    expect($user->onboarding_progress)->toBeEmpty()
        ->and($user->onboarding_completed_at)->toBeNull()
        ->and($user->onboarding_dismissed_at)->toBeNull()
        ->and($user->needsOnboarding())->toBeTrue();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding.tour', OnboardingStep::cases()[0]));
})->with([
    'checklist after completing' => [Checklist::class, 'replay', ['onboarding_completed_at' => '2026-11-30 08:00:00']],
    'checklist after skipping' => [Checklist::class, 'replay', ['onboarding_dismissed_at' => '2026-11-30 08:00:00']],
    'settings after completing' => [Profile::class, 'replayOnboarding', ['onboarding_completed_at' => '2026-11-30 08:00:00']],
    'settings after skipping' => [Profile::class, 'replayOnboarding', ['onboarding_dismissed_at' => '2026-11-30 08:00:00']],
]);

test('the users step is only part of an admin\'s onboarding', function (bool $admin) {
    $user = User::factory()->needsOnboarding()->create(['is_admin' => $admin]);

    expect(onboardStepKeys($user))->toBe(tourStepKeys($admin));
})->with([
    'non-admin' => [false],
    'admin' => [true],
]);

test('an unknown tour step is not found', function () {
    $this->actingAs(User::factory()->create())
        ->get('/onboarding/tour/not-a-step')
        ->assertNotFound();
});

test('a non-admin cannot open the users step', function () {
    $this->actingAs(User::factory()->needsOnboarding()->create())
        ->get(route('onboarding.tour', OnboardingStep::Users))
        ->assertNotFound();
});

test('a user who loses admin rights mid-tour cannot complete the users step', function () {
    $user = User::factory()->admin()->needsOnboarding()->create();
    $tour = Livewire::actingAs($user)->test(Tour::class, ['step' => 'users'])->assertOk();

    $user->forceFill(['is_admin' => false])->save();

    $tour->call('complete')->assertStatus(404);

    expect($user->fresh()->onboarding_progress ?? [])->not->toContain('users');
});

test('guests are sent to the login page from the tour', function () {
    $this->get(route('onboarding.tour', 'categories'))
        ->assertRedirect(route('login'));
});

test('walking the whole tour writes no inventory, requisition or audit records and sends nothing', function () {
    Notification::fake();
    $user = User::factory()->admin()->needsOnboarding()->create();
    $tables = [
        'inventory_transactions', 'inventory_batches', 'stock_receipts', 'requisitions',
        'inventory_adjustments', 'approvals', 'stock_issuances',
        'property_documents', 'property_tags', 'property_tag_prints', 'audit_logs',
    ];
    $countRows = fn () => collect($tables)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    $before = $countRows();

    foreach (tourStepKeys(admin: true) as $step) {
        $this->actingAs($user)
            ->get(route('onboarding.tour', $step))
            ->assertOk();

        Livewire::actingAs($user)
            ->test(Tour::class, ['step' => $step])
            ->call('complete')
            ->assertHasNoErrors();
    }

    expect($countRows())->toBe($before)
        ->and($user->fresh()->onboarding()->finished())->toBeTrue();
    Notification::assertNothingSent();
});

test('a middle step links back to the step before it', function () {
    $user = User::factory()->needsOnboarding()->create();
    $itemsUrl = route('onboarding.tour', ['step' => 'items']);

    $tour = Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'receiving'])
        ->assertViewHas('previousUrl', $itemsUrl);

    expect(enabledBackLink($tour->html()))
        ->not->toBeNull()
        ->getAttribute('href')->toBe($itemsUrl);
});

test('the first step has no previous step and no enabled Back link', function () {
    $user = User::factory()->needsOnboarding()->create();

    $tour = Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'categories'])
        ->assertViewHas('previousUrl', null)
        ->assertSeeHtml('data-test="onboarding-previous-disabled"');

    expect(enabledBackLink($tour->html()))->toBeNull();
});

test('the admin users step links back to audit logs', function () {
    Livewire::actingAs(User::factory()->admin()->needsOnboarding()->create())
        ->test(Tour::class, ['step' => 'users'])
        ->assertViewHas('previousUrl', route('onboarding.tour', ['step' => 'audit-logs']));
});

test('each monitoring step renders its demo data and links to its real page', function (OnboardingStep $step, Closure $demoValue) {
    $expected = $demoValue(DemoScenario::for($step));

    $this->actingAs(User::factory()->needsOnboarding()->create())
        ->get(route('onboarding.tour', $step))
        ->assertOk()
        ->assertSee('href="'.route($step->realRoute()).'"', escape: false)
        ->assertSee($expected);
})->with([
    'stock monitoring' => [OnboardingStep::StockMonitoring, fn (array $demo) => $demo['items'][0]['item_code']],
    'expiration monitoring' => [OnboardingStep::ExpirationMonitoring, fn (array $demo) => $demo['batches'][0]['batch_number']],
    'transaction history' => [OnboardingStep::TransactionHistory, fn () => DemoScenario::DONATION_NUMBER],
    'stock reconciliation' => [OnboardingStep::StockReconciliation, fn (array $demo) => $demo['rows'][0]['name']],
    'reports' => [OnboardingStep::Reports, fn (array $demo) => $demo['by_supplier'][0]['supplier']],
    'audit logs' => [OnboardingStep::AuditLogs, fn (array $demo) => $demo['logs'][0]['record']],
]);

test('stale monitoring progress does not block the tour, the checklist or completion', function () {
    $nonAdminSteps = tourStepKeys(admin: false);
    $user = User::factory()->needsOnboarding()->create([
        'onboarding_progress' => ['categories', 'monitoring'],
    ]);

    $this->actingAs($user)
        ->get(route('onboarding.tour', 'stock-monitoring'))
        ->assertOk()
        ->assertSee('data-test="onboarding-step-list"', escape: false);

    Livewire::actingAs($user)
        ->test(Checklist::class)
        ->assertOk();

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'stock-monitoring'])
        ->assertViewHas('checklist', function (array $checklist) use ($nonAdminSteps) {
            expect(array_column($checklist, 'key'))->toBe($nonAdminSteps)
                ->and(array_keys(array_filter(array_column($checklist, 'complete', 'key'))))->toBe(['categories']);

            return true;
        });

    $user->forceFill(['onboarding_progress' => ['monitoring', ...array_slice($nonAdminSteps, 0, -1)]])->save();

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'audit-logs'])
        ->call('complete')
        ->assertRedirect(route('dashboard'));

    $user->refresh();
    expect($user->onboarding_completed_at)->not->toBeNull()
        ->and($user->onboarding()->finished())->toBeTrue();
});

test('the step checklist lists the visible steps in order with progress and the open step', function (bool $admin) {
    $user = User::factory()->needsOnboarding()->create([
        'is_admin' => $admin,
        'onboarding_progress' => ['categories', 'suppliers'],
    ]);

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'storage-locations'])
        ->assertSeeHtml('data-test="onboarding-step-list"')
        ->assertViewHas('checklist', function (array $checklist) use ($admin) {
            $keys = array_column($checklist, 'key');

            expect($keys)->toBe(tourStepKeys($admin))
                ->and(in_array('users', $keys, true))->toBe($admin)
                ->and(array_keys(array_filter(array_column($checklist, 'current', 'key'))))->toBe(['storage-locations'])
                ->and(array_keys(array_filter(array_column($checklist, 'complete', 'key'))))->toBe(['categories', 'suppliers'])
                ->and($checklist[0])->toMatchArray([
                    'key' => 'categories',
                    'label' => OnboardingStep::Categories->label(),
                    'icon' => OnboardingStep::Categories->icon(),
                    'url' => route('onboarding.tour', ['step' => 'categories']),
                ]);

            if ($admin) {
                expect(end($keys))->toBe('users');
            }

            return true;
        });
})->with([
    'non-admin' => [false],
    'admin' => [true],
]);

test('opening an earlier step by URL does not change onboarding progress or state', function (array $state) {
    $user = User::factory()->needsOnboarding()->create([
        'onboarding_progress' => ['categories', 'suppliers', 'storage-locations', 'items'],
        ...$state,
    ]);
    $snapshot = fn (User $user) => [
        $user->onboarding_progress,
        $user->onboarding_completed_at?->toDateTimeString(),
        $user->onboarding_dismissed_at?->toDateTimeString(),
    ];
    $before = $snapshot($user->fresh());

    foreach (['items', 'suppliers', 'categories'] as $step) {
        $this->actingAs($user)
            ->get(route('onboarding.tour', ['step' => $step]))
            ->assertOk();
    }

    expect($snapshot($user->fresh()))->toBe($before);
})->with([
    'mid-tour' => [[]],
    'completed' => [['onboarding_completed_at' => '2026-11-30 08:00:00']],
    'dismissed' => [['onboarding_dismissed_at' => '2026-11-30 08:00:00']],
]);

test('the step checklist still renders when replaying a finished or skipped tour', function (array $state) {
    $user = User::factory()->needsOnboarding()->create([
        'onboarding_progress' => tourStepKeys(admin: false),
        ...$state,
    ]);

    $this->actingAs($user)
        ->get(route('onboarding.tour', ['step' => 'receiving']))
        ->assertOk()
        ->assertSee('data-test="onboarding-step-list"', escape: false);

    Livewire::actingAs($user)
        ->test(Tour::class, ['step' => 'receiving'])
        ->assertViewHas('checklist', fn (array $checklist) => array_column($checklist, 'key') === tourStepKeys(admin: false)
            && collect($checklist)->every(fn (array $step) => $step['complete']));
})->with([
    'completed' => [['onboarding_completed_at' => '2026-11-30 08:00:00']],
    'dismissed' => [['onboarding_dismissed_at' => '2026-11-30 08:00:00']],
]);

test('each create step opens a demo modal filled from the demo scenario, with its tour steps tied to it', function (OnboardingStep $step, string $modal, array $anchors, array $fields, array $text) {
    $html = $this->actingAs(User::factory()->needsOnboarding()->create())
        ->get(route('onboarding.tour', $step))
        ->assertOk()
        ->getContent();

    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($document);
    $dialog = $xpath->query('//dialog[@data-modal="'.$modal.'"]')->item(0);

    expect($dialog)->not->toBeNull()
        ->and($dialog->textContent)->toContain(...$text);

    $shown = collect($xpath->query('.//input[@value] | .//textarea', $dialog))
        ->map(fn (DOMElement $field) => $field->tagName === 'textarea' ? trim($field->textContent) : $field->getAttribute('value'))
        ->all();

    expect($shown)->toBe($fields);

    foreach ($anchors as $anchor) {
        expect($xpath->query('.//*[@data-tour="'.$anchor.'"]', $dialog)->length)->toBe(1, $anchor);
    }

    // @js() emits JSON.parse('<JSON escaped as a JS string>') for the tour config.
    preg_match("/x-data=\"onboardingTour\(JSON\.parse\('(.*?)'\)\)\"/s", $html, $matches);
    $config = json_decode((string) json_decode('"'.html_entity_decode($matches[1] ?? '', ENT_QUOTES).'"'), true);

    expect(collect($config['steps'] ?? [])->where('modal', $modal)->pluck('anchor')->all())->toBe($anchors);
})->with([
    'items' => [
        OnboardingStep::Items,
        'demo-item-create',
        ['items.form', 'items.property-flag', 'items.save'],
        ['PRP-0001', DemoScenario::PROPERTY_ITEM, 'unit', '1', '1', '5'],
        ['IT Equipment', 'Default Useful Life (Years)'],
    ],
    'categories' => [
        OnboardingStep::Categories,
        'demo-category-create',
        ['categories.form', 'categories.save'],
        [DemoScenario::CATEGORY, 'Drugs and medicines dispensed by the pharmacy'],
        ['Save Category'],
    ],
    'suppliers' => [
        OnboardingStep::Suppliers,
        'demo-supplier-create',
        ['suppliers.form', 'suppliers.save'],
        [DemoScenario::SUPPLIER, 'Maria Santos', '0917 000 0000', 'orders@samplepharma.test', '123 Rizal Avenue, Manila', 'Delivers every other Tuesday'],
        ['Save Supplier'],
    ],
]);

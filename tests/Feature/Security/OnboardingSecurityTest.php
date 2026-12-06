<?php

use App\Enums\OnboardingStep;
use App\Livewire\Onboarding\Checklist;
use App\Livewire\Onboarding\Tour;
use App\Livewire\PublicPortal;
use App\Livewire\Settings\Profile;
use App\Livewire\Users\UserCreateForm;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Suppliers;
use App\Models\User;
use App\Support\Onboarding\DemoScenario;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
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

/**
 * The rendered <dialog> of the named Flux modal, from its opening tag to </dialog>.
 */
function onboardingDialogFromPage(string $html, string $modal): string
{
    $start = strpos($html, 'data-modal="'.$modal.'"');
    expect($start)->not->toBeFalse("The {$modal} dialog is not on the page.");

    $open = strrpos(substr($html, 0, $start), '<dialog');
    $close = strpos($html, '</dialog>', $start);

    return substr($html, $open, $close - $open + strlen('</dialog>'));
}

/**
 * Every string leaf of a demo scenario, so a test can prove none of it reaches the popover copy.
 *
 * @param  array<mixed>  $demo
 * @return list<string>
 */
function onboardingDemoStrings(array $demo): array
{
    $strings = [];

    array_walk_recursive($demo, function (mixed $value) use (&$strings): void {
        // Skip short generic words such as status labels ("Pending", "Approved"), which the copy may name on purpose.
        if (is_string($value) && (mb_strlen(trim($value)) >= 12 || (mb_strlen(trim($value)) >= 4 && preg_match('/\d/', $value)))) {
            $strings[] = trim($value);
        }
    });

    return array_values(array_unique($strings));
}

dataset('onboarding create dialogs', [
    'item create' => [OnboardingStep::Items, 'demo-item-create', 'create-item', 'inventory.item-create-form'],
    'category create' => [OnboardingStep::Categories, 'demo-category-create', 'create-category', 'inventory.category-create-form'],
    'supplier create' => [OnboardingStep::Suppliers, 'demo-supplier-create', 'supplier-form', 'inventory.supplier-form'],
]);

dataset('onboarding demo dialogs', [
    'item create' => [OnboardingStep::Items, 'demo-item-create'],
    'category create' => [OnboardingStep::Categories, 'demo-category-create'],
    'supplier create' => [OnboardingStep::Suppliers, 'demo-supplier-create'],
    'receiving' => [OnboardingStep::Receiving, 'demo-receive'],
    'approvals' => [OnboardingStep::Approvals, 'demo-review'],
    'issuances' => [OnboardingStep::Issuances, 'demo-release'],
    'property documents' => [OnboardingStep::PropertyDocuments, 'demo-par-editor'],
    'property tags' => [OnboardingStep::PropertyTags, 'demo-confirm-printed'],
]);

describe('the demo modal replicas', function () {
    it('renders a dialog with no Livewire action, form or submit button', function (OnboardingStep $step, string $modal) {
        $user = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk()->getContent();
        $dialog = onboardingDialogFromPage($html, $modal);

        preg_match_all('/\swire:([a-z.\-]+)/i', $dialog, $directives);
        $actions = array_values(array_filter(
            $directives[1],
            fn (string $directive): bool => $directive !== 'key' && ! str_starts_with($directive, 'ignore'),
        ));

        expect($actions)->toBe([])
            ->and($dialog)->not->toMatch('/<form\b/i')
            ->not->toMatch('/type="submit"/i')
            ->not->toMatch('/\$wire\b|\$dispatch\b|Livewire\.|formaction=/')
            ->not->toMatch('/\shref="(?!#)/');
    })->with('onboarding demo dialogs');

    it('renders every field in the dialog disabled or read-only', function (OnboardingStep $step, string $modal) {
        $user = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk()->getContent();
        $dialog = onboardingDialogFromPage($html, $modal);

        // Date pickers keep their hour / minute / AM-PM selects inside a panel that only opens from the
        // trigger button, so those are covered by requiring every picker trigger to be disabled instead.
        preg_match_all('/<(input|textarea|select|ui-checkbox|ui-switch|ui-radio-group|ui-select)(?=[\s>])[^>]*>/i', $dialog, $fields);
        $fields = array_values(array_filter($fields[0], fn (string $tag): bool => ! str_contains($tag, 'setTime(')));

        $editable = array_values(array_filter(
            $fields,
            fn (string $tag): bool => ! preg_match('/\s(disabled|readonly)(?=[\s=>\/])/i', $tag)
                && ! preg_match('/type="hidden"/i', $tag),
        ));

        preg_match_all('/<button\b[^>]*x-ref="trigger"[^>]*>/i', $dialog, $pickerTriggers);
        $openPickers = array_values(array_filter($pickerTriggers[0], fn (string $tag): bool => ! preg_match('/\sdisabled(?=[\s=>\/])/i', $tag)));

        expect($fields)->not->toBeEmpty()
            ->and($editable)->toBe([])
            ->and($openPickers)->toBe([]);
    })->with('onboarding demo dialogs');

    it('keeps the dialog source free of write bindings', function (OnboardingStep $step, string $modal) {
        $source = file_get_contents(resource_path("views/livewire/onboarding/steps/{$step->value}.blade.php"));

        preg_match('/<flux:modal name="'.preg_quote($modal, '/').'".*?<\/flux:modal>/s', $source, $block);
        expect($block)->not->toBeEmpty();

        expect($block[0])->not->toMatch('/wire:(?!key\b)[a-z]/i')
            ->not->toMatch('/<form\b|type="submit"|\$wire\b|\{!!|x-html/i');

        // (?:->|[^>]) lets a tag carry PHP like now()->format() without ending the match early.
        preg_match_all('/<(flux:input|flux:textarea)(?=[\s>\/])(?:->|[^>])*>/s', $block[0], $textFields);
        preg_match_all('/<(flux:select|flux:radio\.group|flux:checkbox|flux:switch|x-pillbox|x-date-picker|x-datetime-picker)(?=[\s>\/])(?:->|[^>])*>/s', $block[0], $choiceFields);

        foreach ($textFields[0] as $tag) {
            expect($tag)->toMatch('/\s(readonly|disabled)\b/');
        }

        foreach ($choiceFields[0] as $tag) {
            expect($tag)->toMatch('/\sdisabled\b/');
        }
    })->with('onboarding demo dialogs');

    it('feeds the dialog only from the demo scenario, never from real records', function (OnboardingStep $step, string $modal) {
        $user = User::factory()->needsOnboarding()->create(['name' => 'Real Person Zq7']);
        $realUser = User::factory()->create(['name' => 'Real Colleague Xk9', 'email' => 'real.colleague.xk9@example.com']);

        $html = $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk()->getContent();
        $dialog = onboardingDialogFromPage($html, $modal);

        expect($dialog)->not->toContain($realUser->name)
            ->not->toContain($realUser->email);

        $source = file_get_contents(app_path('Support/Onboarding/DemoScenario.php'));
        expect($source)->not->toMatch('/\bDB::|App\\\\Models\\\\|::query\(|request\(|session\(|Auth::/');
    })->with('onboarding demo dialogs');

    it('hands the popovers static copy only, with no demo values in it', function (OnboardingStep $step, string $modal) {
        $user = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk()->getContent();

        preg_match('/x-data="onboardingTour\((.*?)\)"\s/s', $html, $matches);
        expect($matches)->not->toBeEmpty();

        // @js() emits JSON.parse('<JSON escaped as a JS string>') for arrays.
        $expression = html_entity_decode($matches[1], ENT_QUOTES);
        expect($expression)->toStartWith("JSON.parse('")->toEndWith("')");

        $config = json_decode((string) json_decode('"'.substr($expression, 12, -2).'"'), true);
        expect($config)->toBeArray()->toHaveKey('steps');

        $copy = collect($config['steps'])->flatMap(fn (array $popover) => [$popover['title'] ?? '', $popover['description'] ?? ''])->implode("\n");

        expect($copy)->not->toMatch('/<|>/');

        // The items popovers name the demo medicine as typed text; the variable check below proves it is not interpolated.
        $namedOnPurpose = $step === OnboardingStep::Items ? [DemoScenario::MEDICINE] : [];

        foreach (array_diff(onboardingDemoStrings(DemoScenario::for($step)), $namedOnPurpose) as $value) {
            expect(str_contains($copy, $value))->toBeFalse("Demo value [{$value}] leaked into the {$step->value} popovers.");
        }

        $source = file_get_contents(resource_path("views/livewire/onboarding/steps/{$step->value}.blade.php"));
        preg_match('/<x-onboarding\.tour-steps\b.*?\]"\s*\/>/s', $source, $block);
        expect($block)->not->toBeEmpty();

        preg_match_all('/\$[a-zA-Z_]+/', $block[0], $variables);
        expect(array_values(array_unique($variables[0])))->toBe(['$stepEnum']);
    })->with('onboarding demo dialogs');

    it('writes nothing when a user opens every dialog step', function () {
        $user = User::factory()->needsOnboarding()->create();
        $tables = ['inventory_transactions', 'inventory_batches', 'stock_receipts', 'approvals', 'stock_issuances',
            'issued_property_units', 'property_documents', 'property_tags', 'property_tag_prints', 'audit_logs', 'jobs',
            (new InventoryItems)->getTable(), (new InventoryCategories)->getTable(), (new Suppliers)->getTable()];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        foreach ([OnboardingStep::Categories, OnboardingStep::Suppliers, OnboardingStep::Items, OnboardingStep::Receiving, OnboardingStep::Approvals, OnboardingStep::Issuances, OnboardingStep::PropertyDocuments, OnboardingStep::PropertyTags] as $step) {
            $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk();
        }

        $after = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        expect($after->all())->toBe($before->all())
            ->and($user->fresh()->onboarding_progress)->toBeNull();
    });

    it('mounts no real create form that the dialog or a crafted request could drive', function (OnboardingStep $step, string $modal, string $realModal, string $realComponent) {
        $user = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk()->getContent();
        onboardingDialogFromPage($html, $modal);

        expect($html)->not->toContain('data-modal="'.$realModal.'"');
        expect(fn () => onboardingSnapshotFromPage($html, $realComponent))->toThrow(RuntimeException::class);
    })->with('onboarding create dialogs');

    it('shows no real category, item or supplier on the create step', function (OnboardingStep $step, string $modal) {
        $user = User::factory()->needsOnboarding()->create();
        $category = InventoryCategories::factory()->create(['name' => 'Real Category Qv4']);
        $item = InventoryItems::factory()->create(['name' => 'Real Item Jm8']);
        $supplier = Suppliers::factory()->create(['name' => 'Real Supplier Tb2']);

        $html = $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk()->getContent();
        onboardingDialogFromPage($html, $modal);

        expect($html)->not->toContain($category->name)
            ->not->toContain($item->name)
            ->not->toContain($supplier->name);
    })->with('onboarding create dialogs');

    it('escapes every demo value the step and its dialog print', function (OnboardingStep $step, string $modal) {
        $payload = '"><img src=x onerror=console.log(1)></textarea>';
        $demo = DemoScenario::for($step);

        array_walk_recursive($demo, function (mixed &$value) use ($payload): void {
            if (is_string($value)) {
                $value = $payload;
            }
        });

        view()->share('errors', new ViewErrorBag);
        $this->actingAs(User::factory()->needsOnboarding()->create());

        $html = view("livewire.onboarding.steps.{$step->value}", ['demo' => $demo, 'stepEnum' => $step])->render();
        $dialog = onboardingDialogFromPage($html, $modal);

        expect($html)->not->toContain('<img src=x');
        expect($dialog)->not->toContain($payload)
            ->toContain('&lt;img src=x');
    })->with('onboarding create dialogs');
});

dataset('onboarding monitoring replicas', [
    'stock monitoring' => [OnboardingStep::StockMonitoring],
    'expiration monitoring' => [OnboardingStep::ExpirationMonitoring],
    'transaction history' => [OnboardingStep::TransactionHistory],
    'stock reconciliation' => [OnboardingStep::StockReconciliation],
    'reports' => [OnboardingStep::Reports],
    'audit logs' => [OnboardingStep::AuditLogs],
]);

describe('the monitoring replicas', function () {
    it('keeps the step source free of write bindings', function (OnboardingStep $step) {
        // Blade comments never reach the page, so documentation in them must not trip the check.
        $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents(resource_path("views/livewire/onboarding/steps/{$step->value}.blade.php")));

        expect($source)->not->toMatch('/wire:(?!key\b)[a-z]/i')
            ->not->toMatch('/<form\b|type="submit"|\$wire\b|Livewire\.|formaction=|\{!!|x-html/i');
    })->with('onboarding monitoring replicas');

    it('feeds the step only from the demo scenario, never from real records', function (OnboardingStep $step) {
        $user = User::factory()->needsOnboarding()->create();
        $realUser = User::factory()->create(['name' => 'Real Colleague Xk9', 'email' => 'real.colleague.xk9@example.com']);

        $this->actingAs($user)->get(route('onboarding.tour', $step->value))
            ->assertOk()
            ->assertDontSee($realUser->name)
            ->assertDontSee($realUser->email);
    })->with('onboarding monitoring replicas');

    it('writes nothing when a user opens every monitoring step', function () {
        $user = User::factory()->needsOnboarding()->create();
        $tables = ['inventory_transactions', 'inventory_batches', 'inventory_adjustments', 'stock_receipts', 'approvals',
            'stock_issuances', 'property_documents', 'property_tags', 'property_tag_prints', 'audit_logs', 'jobs'];
        $before = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        foreach ([OnboardingStep::StockMonitoring, OnboardingStep::ExpirationMonitoring, OnboardingStep::TransactionHistory,
            OnboardingStep::StockReconciliation, OnboardingStep::Reports, OnboardingStep::AuditLogs] as $step) {
            $this->actingAs($user)->get(route('onboarding.tour', $step->value))->assertOk();
        }

        $after = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        expect($after->all())->toBe($before->all())
            ->and($user->fresh()->onboarding_progress)->toBeNull();
    });

    it('no longer serves the retired monitoring step', function (string $path) {
        $user = User::factory()->needsOnboarding()->create();

        $this->actingAs($user)->get($path)->assertNotFound();
    })->with(['/onboarding/tour/monitoring', '/onboarding/monitoring']);
});

describe('the mark-existing-users-as-onboarded migration', function () {
    $migrationPath = 'migrations/2026_12_01_145735_mark_existing_users_as_onboarded.php';

    it('sets only onboarding_completed_at, and only where both timestamps are null', function () use ($migrationPath) {
        $this->travelTo('2026-12-01 09:00:00');

        $pending = User::factory()->needsOnboarding()->create(['onboarding_progress' => ['categories']]);
        $dismissed = User::factory()->needsOnboarding()->create(['onboarding_dismissed_at' => '2026-11-20 10:00:00']);
        $admin = User::factory()->admin()->needsOnboarding()->create(['is_active' => false]);

        $columns = ['name', 'email', 'password', 'remember_token', 'email_verified_at', 'is_admin', 'is_active',
            'notify_stock_alerts', 'onboarding_progress', 'onboarding_dismissed_at', 'two_factor_secret'];
        $snapshot = fn () => DB::table('users')->orderBy('id')->get($columns)->map(fn ($row) => (array) $row)->all();
        $before = $snapshot();

        (require database_path($migrationPath))->up();

        expect($snapshot())->toBe($before);

        expect($pending->fresh()->onboarding_completed_at?->toDateTimeString())->toBe('2026-12-01 09:00:00')
            ->and($admin->fresh()->onboarding_completed_at?->toDateTimeString())->toBe('2026-12-01 09:00:00')
            ->and($dismissed->fresh()->onboarding_completed_at)->toBeNull();
    });

    it('takes no input from the request, session or environment', function () use ($migrationPath) {
        $migration = require database_path($migrationPath);
        $up = new ReflectionMethod($migration, 'up');

        expect($up->getNumberOfParameters())->toBe(0);

        $source = file_get_contents(database_path($migrationPath));
        expect($source)->not->toMatch('/request\(|Request::|session\(|env\(|config\(|\$_(GET|POST|REQUEST|SERVER|ENV)|DB::raw|whereRaw|DB::statement|->delete\(|->truncate\(/');
    });

    it('still sends users created after it through onboarding', function () use ($migrationPath) {
        (require database_path($migrationPath))->up();

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(UserCreateForm::class)
            ->set('form.name', 'Later Hire')
            ->set('form.email', 'later.hire@example.com')
            ->set('form.password', 'Str0ng!Passw0rd#2026')
            ->set('form.password_confirmation', 'Str0ng!Passw0rd#2026')
            ->call('save')
            ->assertHasNoErrors();

        $hire = User::where('email', 'later.hire@example.com')->firstOrFail();

        expect($hire->needsOnboarding())->toBeTrue();

        $this->actingAs($hire)->get(route('dashboard'))
            ->assertRedirect(route('onboarding.tour', OnboardingStep::Categories->value));
    });
});

describe('the locked tour step', function () {
    it('rejects a client that rewrites the step to one it was not given', function () {
        $user = User::factory()->needsOnboarding()->create();

        expect(fn () => Livewire::actingAs($user)
            ->test(Tour::class, ['step' => OnboardingStep::Categories->value])
            ->set('step', OnboardingStep::AuditLogs->value))
            ->toThrow(CannotUpdateLockedPropertyException::class);

        expect($user->fresh()->onboarding_progress)->toBeNull();
    });

    it('rejects a tampered snapshot that points a non-admin at the users step', function () {
        $staff = User::factory()->needsOnboarding()->create();

        $html = $this->actingAs($staff)
            ->get(route('onboarding.tour', OnboardingStep::StockMonitoring->value))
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
            ->test(Tour::class, ['step' => OnboardingStep::AuditLogs->value])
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

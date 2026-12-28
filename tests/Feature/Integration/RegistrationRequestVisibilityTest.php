<?php

use App\Livewire\Configurations\PropertySettings as PropertySettingsPage;
use App\Livewire\PropertyManagement\RegistrationRequests;
use App\Models\AuditLogs;
use App\Models\PropertyDocuments;
use App\Models\PropertyRegistrationRequests;
use App\Models\User;
use App\Support\Breadcrumbs;
use App\Support\IntegrationSettings;
use App\Support\PropertySettings;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

require_once __DIR__.'/IntegrationHelpers.php';

beforeEach(function () {
    fakeAreaHierarchy();
    config(['services.pmss.url' => 'https://pmss.test/', 'services.pmss.token' => 'secret-token']);
    Http::preventStrayRequests();
    $this->staff = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
});

/**
 * The page names offered by the Property Management breadcrumb dropdown.
 *
 * @return list<string>
 */
function propertyManagementPages(User $user): array
{
    test()->actingAs($user);

    return array_column(Breadcrumbs::for('property-management.register')[1]['pages'], 'label');
}

function assertRegistrationRequestsShownTo(User $user): void
{
    test()->actingAs($user)->get(route('property-management.registration-requests'))
        ->assertOk()
        ->assertSee('Experimental Feature');

    test()->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-tour="nav.registration-requests"', false)
        ->assertDontSee('Experimental Feature');

    Livewire::test(RegistrationRequests::class)->assertSee('Experimental Feature');

    expect(propertyManagementPages($user))->toContain('Registration Requests');
}

describe('access', function () {
    it('is hidden from staff by default', function () {
        expect(IntegrationSettings::registrationRequestsVisible())->toBeFalse();

        $this->actingAs($this->staff)->get(route('property-management.registration-requests'))->assertForbidden();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-tour="nav.registration-requests"', false)
            ->assertDontSee(route('property-management.registration-requests'), false)
            ->assertDontSee('Experimental Feature');

        Livewire::test(RegistrationRequests::class)->assertForbidden();

        expect(propertyManagementPages($this->staff))
            ->toContain('Property Register')
            ->not->toContain('Registration Requests');
    });

    it('is always shown to an admin', function () {
        assertRegistrationRequestsShownTo($this->admin);
    });

    it('is shown to staff once switched on', function () {
        IntegrationSettings::setRegistrationRequestsVisible(true);

        assertRegistrationRequestsShownTo($this->staff);
    });

    it('refuses an already open page once it is hidden again', function (string $action, array $arguments) {
        Http::fake();
        IntegrationSettings::setRegistrationRequestsVisible(true);
        $pending = PropertyRegistrationRequests::factory()->create();
        $item = itemIn(ictCategory());
        $this->actingAs($this->staff);
        $page = Livewire::test(RegistrationRequests::class)->assertOk();
        IntegrationSettings::setRegistrationRequestsVisible(false);
        $auditEntries = AuditLogs::count();
        $arguments = array_map(fn (?string $argument) => match ($argument) {
            ':request' => $pending->id,
            ':item' => $item->id,
            default => $argument,
        }, $arguments);

        $page->call($action, ...$arguments)->assertForbidden();

        expect($pending->fresh()->isPending())->toBeTrue()
            ->and(PropertyDocuments::count())->toBe(0)
            ->and(AuditLogs::count())->toBe($auditEntries);
        Http::assertNothingSent();
    })->with([
        'fetch' => ['fetchNewRequests', []],
        'accept' => ['accept', [':request', 'par', null, ':item']],
        'reject' => ['reject', [':request', 'Not hospital property']],
    ]);
});

describe('switch in Property Settings', function () {
    it('lets an admin turn the page on and back off', function () {
        $this->actingAs($this->admin);

        Livewire::test(PropertySettingsPage::class)
            ->assertSeeHtml('form.show_registration_requests')
            ->assertSet('form.show_registration_requests', false)
            ->set('form.show_registration_requests', true)
            ->call('save')
            ->assertHasNoErrors();

        expect(IntegrationSettings::registrationRequestsVisible())->toBeTrue();

        Livewire::test(PropertySettingsPage::class)
            ->assertSet('form.show_registration_requests', true)
            ->set('form.show_registration_requests', false)
            ->call('save')
            ->assertHasNoErrors();

        expect(IntegrationSettings::registrationRequestsVisible())->toBeFalse();
    });

    it('rejects a value that is not yes or no', function () {
        $this->actingAs($this->admin);

        Livewire::test(PropertySettingsPage::class)
            ->set('form.show_registration_requests', 'sometimes')
            ->call('save')
            ->assertHasErrors('form.show_registration_requests');

        expect(IntegrationSettings::registrationRequestsVisible())->toBeFalse();
    });

    it('is not offered to staff, and setting it by hand changes nothing', function (bool $stored) {
        IntegrationSettings::setRegistrationRequestsVisible($stored);
        $this->actingAs($this->staff);

        Livewire::test(PropertySettingsPage::class)
            ->assertDontSeeHtml('form.show_registration_requests')
            ->set('form.show_registration_requests', ! $stored)
            ->set('form.entity_address', 'Tacloban City')
            ->call('save')
            ->assertHasNoErrors();

        expect(IntegrationSettings::registrationRequestsVisible())->toBe($stored)
            ->and(PropertySettings::entityAddress())->toBe('Tacloban City');
    })->with([
        'while hidden' => [false],
        'while shown' => [true],
    ]);
});

it('still accepts a request from PMSS while the page is hidden', function () {
    ictCategory();
    Sanctum::actingAs($this->staff, ['registration-requests:create']);

    $this->postJson('/api/v1/property-registration-requests', [
        'external_ref' => 'PMSS-2001',
        'equipment_type_code' => 'LAPTOP',
        'description' => 'Laptop Computer 14"',
        'brand' => 'Dell',
        'model' => 'Latitude',
        'serial_number' => 'SN-1',
        'custodian_name' => 'Jane Requester',
    ])->assertCreated();

    expect(PropertyRegistrationRequests::sole()->external_ref)->toBe('PMSS-2001');
});

<?php

use App\Enums\AuditAction;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Livewire\PropertyManagement\PropertyDocumentEditor;
use App\Livewire\PropertyManagement\PropertyRegister;
use App\Models\AuditLogs;
use App\Models\IssuedPropertyUnits;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\User;
use App\Services\Property\PropertyDocumentDrafter;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-11-27 09:00:00');
    $this->actingAs(User::factory()->create(['name' => 'Sam Custodian']));
    fakeAreaHierarchy();
});

/**
 * One line with the given property number on its own document: a finalized,
 * active SPLV ICS unless $type or $document say otherwise.
 *
 * @param  array<string, mixed>  $document
 * @param  array<string, mixed>  $line
 */
function registerLine(string $propertyNumber, array $document = [], array $line = [], string $type = 'ics-splv'): PropertyDocumentLines
{
    $factory = match ($type) {
        'ics-splv' => PropertyDocuments::factory()->ics(PropertyClass::Splv),
        'ics-sphv' => PropertyDocuments::factory()->ics(PropertyClass::Sphv),
        'par' => PropertyDocuments::factory()->par(),
    };

    if (($document['status'] ?? null) !== PropertyDocumentStatus::Draft) {
        $factory = $factory->finalized();
    }

    return PropertyDocumentLines::factory()
        ->for($factory->create($document), 'document')
        ->create(['property_number' => $propertyNumber, ...$line]);
}

function registerPage(): Testable
{
    return Livewire::withoutLazyLoading()->test(PropertyRegister::class);
}

/**
 * The property numbers the register currently lists, sorted.
 *
 * @return list<string>
 */
function registered(Testable $page): array
{
    return collect($page->instance()->lines->items())->pluck('property_number')->sort()->values()->all();
}

it('redirects guests to the login page', function () {
    auth()->logout();

    $this->get(route('property-management.register'))->assertRedirect(route('login'));
});

it('renders for a signed-in user', function () {
    registerLine('LV-1', ['to_name' => 'Juan Cruz']);

    $this->get(route('property-management.register'))->assertOk()->assertSee('LV-1');
});

it('lists only active finalized lines until another status is picked', function () {
    registerLine('ACTIVE');
    registerLine('DRAFT', ['status' => PropertyDocumentStatus::Draft]);
    registerLine('RETURNED', ['status' => PropertyDocumentStatus::Returned]);
    registerLine('TRANSFERRED', ['status' => PropertyDocumentStatus::Transferred]);

    $page = registerPage()->assertSet('status', 'active');

    expect(registered($page))->toBe(['ACTIVE'])
        ->and(registered($page->set('status', 'returned')))->toBe(['RETURNED'])
        ->and(registered($page->set('status', 'transferred')))->toBe(['TRANSFERRED'])
        ->and(registered($page->set('status', '')))->toBe(['ACTIVE', 'RETURNED', 'TRANSFERRED']);
});

it('matches the accountable person regardless of case and surrounding spaces', function () {
    registerLine('JUAN-1', ['to_name' => 'Juan Cruz']);
    registerLine('JUAN-2', ['to_name' => ' juan cruz ']);
    registerLine('PEDRO', ['to_name' => 'Pedro Penduko']);
    registerLine('JUANA', ['to_name' => 'Juan Cruzada']);

    $page = registerPage()->set('accountable', '  JUAN CRUZ ');

    expect(registered($page))->toBe(['JUAN-1', 'JUAN-2'])
        ->and(registered($page->call('clearAccountable')))->toBe(['JUAN-1', 'JUAN-2', 'JUANA', 'PEDRO']);
});

it('offers each accountable person once', function () {
    registerLine('A', ['to_name' => 'Juan Cruz']);
    registerLine('B', ['to_name' => ' juan cruz ']);
    registerLine('C', ['to_name' => 'Pedro Penduko']);

    $names = collect(registerPage()->instance()->accountableOptions)
        ->keys()
        ->map(fn (string $name): string => mb_strtolower(trim($name)))
        ->sort()
        ->values()
        ->all();

    expect($names)->toBe(['juan cruz', 'pedro penduko']);
});

it('treats upper and lower case Ñ as the same person', function () {
    registerLine('PENA-1', ['to_name' => 'José PEÑA']);
    registerLine('PENA-2', ['to_name' => 'josé peña']);

    $page = registerPage();
    $names = array_keys($page->instance()->accountableOptions);

    expect($names)->toHaveCount(1)
        ->and(registered($page->set('accountable', $names[0])))->toBe(['PENA-1', 'PENA-2']);
});

it('filters by document type', function (string $type, array $expected) {
    registerLine('SPLV');
    registerLine('SPHV', type: 'ics-sphv');
    registerLine('PAR', type: 'par');

    expect(registered(registerPage()->set('type', $type)))->toBe($expected);
})->with([
    'SPLV ICS' => ['ics-splv', ['SPLV']],
    'SPHV ICS' => ['ics-sphv', ['SPHV']],
    'PAR' => ['par', ['PAR']],
]);

it('filters by location', function () {
    registerLine('EMERGENCY', ['location_area_id' => 11, 'location' => 'Emergency Unit (EU)']);
    registerLine('ACCOUNTING', ['location_area_id' => 48, 'location' => 'Accounting Section (AS)']);
    registerLine('NOWHERE');

    expect(registered(registerPage()->set('location', '11')))->toBe(['EMERGENCY']);
});

it('searches by property number and serial number', function (string $search) {
    registerLine('LV2026-0001', line: ['serial_number' => 'SN-ALPHA']);
    registerLine('LV2026-0002', line: ['serial_number' => 'SN-BRAVO']);

    expect(registered(registerPage()->set('search', $search)))->toBe(['LV2026-0002']);
})->with([
    'property number' => 'LV2026-0002',
    'serial number' => 'SN-BRAVO',
]);

it('totals exactly the lines the filters leave, to the centavo', function () {
    $juan = ['to_name' => 'Juan Cruz', 'to_position' => 'Nurse II'];
    registerLine('A', $juan, ['quantity' => 3, 'unit_cost' => '1196.11']);
    registerLine('B', $juan, ['quantity' => 7, 'unit_cost' => '0.10']);
    registerLine('C', $juan, ['quantity' => 1, 'unit_cost' => '500.01']);
    registerLine('OTHER', ['to_name' => 'Pedro Penduko'], ['quantity' => 5, 'unit_cost' => '999.99']);
    registerLine('RETURNED', [...$juan, 'status' => PropertyDocumentStatus::Returned], ['unit_cost' => '42.00']);
    registerLine('DRAFT', [...$juan, 'status' => PropertyDocumentStatus::Draft], ['unit_cost' => '77.00']);

    $summary = registerPage()->set('accountable', 'Juan Cruz')->instance()->summary;

    expect($summary)->toMatchArray([
        'count' => 3,
        'qty' => 11,
        'total_cost' => '4089.04',
        'name' => 'Juan Cruz',
        'position' => 'Nurse II',
    ]);
});

it('never lists drafts, even when the browser asks for them', function () {
    registerLine('ACTIVE');
    registerLine('DRAFT', ['status' => PropertyDocumentStatus::Draft]);

    expect(registered(registerPage()->set('status', 'draft')))->toBe(['ACTIVE'])
        ->and(registered(registerPage()->set('status', 'junk')))->toBe(['ACTIVE']);
});

it('ignores a sort column or type it does not know', function () {
    registerLine('SPLV');
    registerLine('PAR', type: 'par');

    $page = registerPage()
        ->set('type', 'junk')
        ->set('sortBy', 'password')
        ->set('sortDirection', 'sideways')
        ->assertOk();

    expect(registered($page))->toBe(['PAR', 'SPLV'])
        ->and(registered($page->call('sort', 'unit_cost) --')))->toBe(['PAR', 'SPLV']);
});

it('exports only the lines the filters leave', function () {
    registerLine('JUAN-EU', ['to_name' => 'Juan Cruz', 'location_area_id' => 11]);
    registerLine('JUAN-AS', ['to_name' => 'Juan Cruz', 'location_area_id' => 48]);
    registerLine('PEDRO-EU', ['to_name' => 'Pedro Penduko', 'location_area_id' => 11]);

    $page = registerPage()
        ->set('accountable', 'Juan Cruz')
        ->set('location', '11')
        ->call('exportXlsx')
        ->assertFileDownloaded('property-register-20261127-090000.xlsx');

    $cells = collect(downloadedXlsxRows($page))->flatten();

    expect($cells)->toContain('JUAN-EU')
        ->not->toContain('JUAN-AS')
        ->not->toContain('PEDRO-EU');
});

it('exports a pdf of the filtered lines', function () {
    registerLine('JUAN', ['to_name' => 'Juan Cruz']);
    registerLine('PEDRO', ['to_name' => 'Pedro Penduko']);
    $pdfData = [];
    View::composer('pdf.monitoring-table', function ($composed) use (&$pdfData): void {
        $pdfData = $composed->getData();
    });

    $page = registerPage()
        ->set('accountable', 'Juan Cruz')
        ->call('exportPdf')
        ->assertFileDownloaded('property-register-20261127-090000.pdf');

    expect(base64_decode($page->effects['download']['content']))->toStartWith('%PDF')
        ->and(array_column($pdfData['sections'][0]['rows'], 0))->toBe(['JUAN']);
});

it('refuses an export over the row limit', function (string $format, string $action) {
    registerLine('A');
    registerLine('B');
    config(["exports.{$format}_max_rows" => 1, 'exports.page_limits' => []]);

    $page = registerPage();

    expect($page->instance()->checkExport($format))->toMatchArray(['allowed' => false, 'rows' => 2, 'limit' => 1]);

    $page->call($action)
        ->assertNoFileDownloaded()
        ->assertDispatched('toast-show');
})->with([
    'Excel' => ['xlsx', 'exportXlsx'],
    'PDF' => ['pdf', 'exportPdf'],
]);

it('prefills a drafted document with the office on the RIS', function () {
    $unit = IssuedPropertyUnits::factory()->ofClass(PropertyClass::Splv)->create();
    $issuance = $unit->stockIssuanceBatch->stockIssuanceItem->stockIssuance;
    $issuance->requisition->update(['office_area_id' => 11, 'office' => 'Emergency Unit (EU)']);

    $document = app(PropertyDocumentDrafter::class)->forIssuance($issuance)->sole();

    expect($document->fresh()->only('location_area_id', 'location'))->toBe([
        'location_area_id' => 11,
        'location' => 'Emergency Unit (EU)',
    ]);
});

/**
 * The editor on a new SPLV ICS that is complete apart from its location.
 */
function unplacedIcs(): Testable
{
    $page = Livewire::test(PropertyDocumentEditor::class)->call('create', 'ics', 'splv');

    foreach ([
        'document_number' => 'SPLV-2026-11-001',
        'fund_cluster' => '01 - Regular Agency Fund',
        'from_name' => 'Sam Custodian',
        'from_position' => 'Supply Officer III',
        'to_name' => 'Jane Requester',
        'to_position' => 'Nurse II',
        'lines.0.item_name' => 'Electric Fan',
        'lines.0.unit' => 'unit',
        'lines.0.unit_cost' => '1196.11',
        'lines.0.quantity' => 1,
        'lines.0.serial_number' => 'SN-0001',
        'lines.0.property_number' => 'LV2026-0001',
        'lines.0.estimated_useful_life_years' => 5,
        'lines.0.date_acquired' => '2026-10-01',
    ] as $field => $value) {
        $page->set("form.{$field}", $value);
    }

    return $page;
}

it('refuses to finalize a document without a known location', function (mixed $areaId) {
    unplacedIcs()
        ->set('form.location_area_id', $areaId)
        ->call('finalize')
        ->assertHasErrors(['form.location_area_id']);

    expect(PropertyDocuments::count())->toBe(0);
})->with([
    'no location' => [null],
    'an area that does not exist' => [999],
]);

it('still allows a correction to a finalized document that never had a location', function () {
    unplacedIcs()->set('form.location_area_id', 11)->call('finalize')->assertHasNoErrors();
    $document = PropertyDocuments::sole();
    $document->forceFill(['location_area_id' => null, 'location' => null])->saveQuietly();

    Livewire::test(PropertyDocumentEditor::class)
        ->call('edit', $document->id)
        ->set('form.to_name', 'Juan Receiver')
        ->set('form.change_reason', 'Wrong name typed')
        ->call('save')
        ->assertHasNoErrors();

    expect($document->fresh()->to_name)->toBe('Juan Receiver');
});

it('refuses to blank the location of a finalized document', function () {
    unplacedIcs()->set('form.location_area_id', 11)->call('finalize')->assertHasNoErrors();
    $document = PropertyDocuments::sole();

    Livewire::test(PropertyDocumentEditor::class)
        ->call('edit', $document->id)
        ->set('form.location_area_id', null)
        ->set('form.change_reason', 'Clearing it')
        ->call('save')
        ->assertHasErrors(['form.location_area_id']);

    expect($document->fresh()->location_area_id)->toBe(11);
});

it('needs a reason to move a finalized document and logs the move', function () {
    unplacedIcs()->set('form.location_area_id', 11)->call('finalize')->assertHasNoErrors();
    $document = PropertyDocuments::sole();
    $logsBefore = AuditLogs::count();
    $page = Livewire::test(PropertyDocumentEditor::class)
        ->call('edit', $document->id)
        ->set('form.location_area_id', 48);

    $page->call('save')->assertHasErrors(['form.change_reason']);

    expect($document->fresh()->location_area_id)->toBe(11)
        ->and(AuditLogs::count())->toBe($logsBefore);

    $page->set('form.change_reason', 'Moved to the accounting office')->call('save')->assertHasNoErrors();

    $log = AuditLogs::query()->latest('id')->first();

    expect($document->fresh()->location_area_id)->toBe(48)
        ->and($document->fresh()->location)->toContain('Accounting Section')
        ->and(AuditLogs::count())->toBe($logsBefore + 1)
        ->and($log->action)->toBe(AuditAction::Updated)
        ->and($log->reason)->toBe('Moved to the accounting office')
        ->and($log->new_values)->toHaveKey('location_area_id', 48);
});

<?php

use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Livewire\PropertyManagement\InventoryCustodianSlips;
use App\Livewire\PropertyManagement\PropertyAcknowledgmentReceipts;
use App\Livewire\PropertyManagement\PropertyDocumentList;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo('2026-11-27 09:00:00');
});

/**
 * Five ICS documents and one PAR:
 *  SPLV-2026-11-001 Active, renewal in 10 days, from RIS 26102455 (Emergency Unit) and the issuance, 2 lines
 *  SPHV-2026-11-002 Active, renewal in 400 days, Pedro Penduko, fund 05 - Trust Fund, an office chair
 *  SPLV-2026-11-003 Active, renewal 5 days overdue
 *  SPLV-2026-11-004 Returned, renewal in 5 days
 *  draft ICS with no number
 *  PAR 2026-11-005 Active, renewal in 10 days
 *
 * @return array{issuance: StockIssuances, first: PropertyDocuments, empty: PropertyDocuments}
 */
function listFixture(): array
{
    $requisition = Requisitions::factory()->approved()->create(['ris_number' => '26102455', 'office' => 'Emergency Unit (EU)']);
    $issuance = StockIssuances::factory()->for($requisition, 'requisition')->create();

    $first = PropertyDocuments::factory()->ics(PropertyClass::Splv)->finalized()->create([
        'document_number' => 'SPLV-2026-11-001',
        'to_name' => 'Jane Requester',
        'fund_cluster' => '01 - Regular Agency Fund',
        'requisition_id' => $requisition->id,
        'stock_issuance_id' => $issuance->id,
        'renewal_due_on' => today()->addDays(10),
    ]);
    PropertyDocumentLines::factory()->for($first, 'document')->create(['item_name' => 'Electric Fan', 'property_number' => 'LV2026-0001', 'serial_number' => 'SN-0001', 'unit_cost' => '1196.11', 'quantity' => 1]);
    PropertyDocumentLines::factory()->for($first, 'document')->create(['item_name' => 'Wall Clock', 'property_number' => 'LV2026-0002', 'serial_number' => null, 'unit_cost' => '500.00', 'quantity' => 3]);

    $chair = PropertyDocuments::factory()->ics(PropertyClass::Sphv)->finalized()->create([
        'document_number' => 'SPHV-2026-11-002',
        'to_name' => 'Pedro Penduko',
        'fund_cluster' => '05 - Trust Fund',
        'renewal_due_on' => today()->addDays(400),
    ]);
    PropertyDocumentLines::factory()->for($chair, 'document')->create(['item_name' => 'Office Chair', 'property_number' => 'HV2026-0001', 'serial_number' => 'SN-CH-9', 'unit_cost' => '6000.00']);

    $empty = PropertyDocuments::factory()->ics(PropertyClass::Splv)->finalized()->create(['document_number' => 'SPLV-2026-11-003', 'to_name' => 'Ana Reyes', 'renewal_due_on' => today()->subDays(5)]);
    PropertyDocuments::factory()->ics(PropertyClass::Splv)->finalized()->create(['document_number' => 'SPLV-2026-11-004', 'to_name' => 'Ana Reyes', 'status' => PropertyDocumentStatus::Returned, 'renewal_due_on' => today()->addDays(5)]);
    PropertyDocuments::factory()->ics(PropertyClass::Splv)->create(['to_name' => 'Ana Reyes']);
    PropertyDocuments::factory()->par()->finalized()->create(['document_number' => '2026-11-005', 'to_name' => 'Jane Requester', 'renewal_due_on' => today()->addDays(10)]);

    return ['issuance' => $issuance, 'first' => $first, 'empty' => $empty];
}

/**
 * The document numbers a list currently shows, sorted, with "draft" for drafts.
 *
 * @return list<string>
 */
function listedNumbers(Testable $page): array
{
    return $page->instance()->documents->getCollection()
        ->map(fn (PropertyDocuments $document) => $document->document_number ?? 'draft')
        ->sort()
        ->values()
        ->all();
}

it('lists only ICS documents on the ICS page and only PARs on the PAR page', function () {
    listFixture();

    expect(listedNumbers(Livewire::test(InventoryCustodianSlips::class)))
        ->toBe(['SPHV-2026-11-002', 'SPLV-2026-11-001', 'SPLV-2026-11-003', 'SPLV-2026-11-004', 'draft'])
        ->and(listedNumbers(Livewire::test(PropertyAcknowledgmentReceipts::class)))->toBe(['2026-11-005']);
});

it('renders both list pages', function () {
    listFixture();

    $this->get(route('property-management.ics'))->assertOk();
    $this->get(route('property-management.par'))->assertOk();
});

it('adds each document\'s line count and total', function () {
    ['first' => $first, 'empty' => $empty] = listFixture();

    $documents = Livewire::test(InventoryCustodianSlips::class)->instance()->documents->getCollection()->keyBy('id');

    expect([$documents[$first->id]->lines_count, $documents[$first->id]->lines_total])->toBe([2, '2696.11'])
        ->and([$documents[$empty->id]->lines_count, $documents[$empty->id]->lines_total])->toBe([0, '0.00']);
});

it('searches the document, its lines and its source RIS', function (string $term, array $expected) {
    listFixture();

    expect(listedNumbers(Livewire::test(InventoryCustodianSlips::class)->set('search', $term)))->toBe($expected);
})->with([
    'document number' => ['SPHV-2026', ['SPHV-2026-11-002']],
    'property number' => ['LV2026-0002', ['SPLV-2026-11-001']],
    'serial number' => ['SN-CH-9', ['SPHV-2026-11-002']],
    'item name' => ['Office Chair', ['SPHV-2026-11-002']],
    'accountable person' => ['Pedro', ['SPHV-2026-11-002']],
    'fund cluster' => ['05 - Trust', ['SPHV-2026-11-002']],
    'RIS number' => ['26102455', ['SPLV-2026-11-001']],
    'office' => ['Emergency Unit', ['SPLV-2026-11-001']],
]);

it('filters by status', function (string $status, array $expected) {
    listFixture();

    expect(listedNumbers(Livewire::test(InventoryCustodianSlips::class)->set('status', $status)))->toBe($expected);
})->with([
    'returned' => ['returned', ['SPLV-2026-11-004']],
    'draft' => ['draft', ['draft']],
    'an unknown status shows everything' => ['lost', ['SPHV-2026-11-002', 'SPLV-2026-11-001', 'SPLV-2026-11-003', 'SPLV-2026-11-004', 'draft']],
]);

it('shows active documents due for renewal within 30 days, including overdue ones', function () {
    listFixture();

    expect(listedNumbers(Livewire::test(InventoryCustodianSlips::class)->set('renewalDue', true)))
        ->toBe(['SPLV-2026-11-001', 'SPLV-2026-11-003']);
});

it('counts a renewal due on the 30th day as due and one on the 31st as not', function () {
    foreach (['SPLV-2026-11-030' => 30, 'SPLV-2026-11-031' => 31] as $number => $days) {
        PropertyDocuments::factory()->ics(PropertyClass::Splv)->finalized()->create([
            'document_number' => $number,
            'renewal_due_on' => today()->addDays($days),
        ]);
    }

    expect(listedNumbers(Livewire::test(InventoryCustodianSlips::class)->set('renewalDue', true)))
        ->toBe(['SPLV-2026-11-030']);
});

it('shows only the documents drafted from the issuance in the address', function () {
    ['issuance' => $issuance] = listFixture();

    $page = Livewire::withQueryParams(['issuance' => $issuance->id])->test(InventoryCustodianSlips::class);

    expect(listedNumbers($page))->toBe(['SPLV-2026-11-001']);

    expect(listedNumbers($page->call('clearIssuance')))->toHaveCount(5);
});

it('treats % and _ in the search as literal characters', function (string $term, array $expected) {
    listFixture();
    PropertyDocuments::factory()->ics(PropertyClass::Splv)->finalized()->create(['document_number' => 'SPLV-2026-11-006', 'to_name' => 'Ana_Reyes', 'fund_cluster' => '100% Grant']);

    expect(listedNumbers(Livewire::test(InventoryCustodianSlips::class)->set('search', $term)))->toBe($expected);
})->with([
    '%' => ['%', ['SPLV-2026-11-006']],
    '_' => ['_', ['SPLV-2026-11-006']],
]);

it('renders the New SPLV and SPHV ICS buttons with their class as JSON', function () {
    $html = Livewire::test(InventoryCustodianSlips::class)->html();

    expect($html)->toContain("icsClass: 'splv'")
        ->toContain("icsClass: 'sphv'")
        ->not->toContain('@js(');
});

dataset('batch print lists', [
    'ICS' => [InventoryCustodianSlips::class, PropertyDocumentType::Ics, PropertyDocumentType::Par],
    'PAR' => [PropertyAcknowledgmentReceipts::class, PropertyDocumentType::Par, PropertyDocumentType::Ics],
]);

function listDocument(PropertyDocumentType $type, ?string $number, string $toName = 'Jane Requester'): PropertyDocuments
{
    $factory = $type === PropertyDocumentType::Ics
        ? PropertyDocuments::factory()->ics()
        : PropertyDocuments::factory()->par();

    if ($number !== null) {
        $factory = $factory->finalized();
    }

    return $factory->create(['document_number' => $number, 'to_name' => $toName]);
}

/**
 * The selected ids as sorted integers (checkboxes send strings).
 *
 * @return list<int>
 */
function selectedIds(Testable $page): array
{
    return collect($page->instance()->selected)->map(fn ($id) => (int) $id)->sort()->values()->all();
}

it('adds only the numbered documents on the current page to the selection', function (string $component, PropertyDocumentType $type) {
    // Ascending by number, the draft (null) sorts first: page one is the draft, 001 and 002.
    listDocument($type, null);
    $first = listDocument($type, 'DOC-001');
    $second = listDocument($type, 'DOC-002');
    $earlier = listDocument($type, 'DOC-003');

    $page = Livewire::test($component)
        ->set('perPage', 3)
        ->call('sort', 'document_number')
        ->set('selected', [$earlier->id])
        ->call('selectPage');

    expect(selectedIds($page))->toBe([$first->id, $second->id, $earlier->id]);
})->with('batch print lists');

it('selects every numbered document matching the filters', function (string $component, PropertyDocumentType $type, PropertyDocumentType $otherType) {
    $first = listDocument($type, 'DOC-001', 'Ana Reyes');
    $second = listDocument($type, 'DOC-002', 'Ana Reyes');
    listDocument($type, 'DOC-003', 'Pedro Penduko');
    listDocument($type, null, 'Ana Reyes');
    listDocument($otherType, 'OTHER-001', 'Ana Reyes');

    $page = Livewire::test($component)
        ->set('perPage', 1)
        ->set('search', 'Ana')
        ->call('selectAllMatching');

    expect(selectedIds($page))->toBe([$first->id, $second->id]);
})->with('batch print lists');

it('caps select all matching at 50 documents and says so in a toast', function (string $component, PropertyDocumentType $type) {
    foreach (range(1, 51) as $number) {
        listDocument($type, sprintf('DOC-%03d', $number));
    }

    $page = Livewire::test($component)->call('selectAllMatching');

    expect(selectedIds($page))->toHaveCount(50);
    $page->assertDispatched('toast-show', fn (string $event, array $params) => $params['dataset']['variant'] === 'warning');
})->with('batch print lists');

it('empties the selection when it is cleared', function (string $component, PropertyDocumentType $type) {
    listDocument($type, 'DOC-001');

    $page = Livewire::test($component)->call('selectPage')->call('clearSelection');

    expect(selectedIds($page))->toBe([]);
})->with('batch print lists');

it('keeps the selection when a filter hides the selected documents', function (string $component, PropertyDocumentType $type) {
    $document = listDocument($type, 'DOC-001');

    $page = Livewire::test($component)
        ->set('selected', [$document->id])
        ->set('search', 'nothing matches this')
        ->set('status', 'returned');

    expect(selectedIds($page))->toBe([$document->id]);
})->with('batch print lists');

it('opens the batch PDF with the printable selection in list order', function (string $component, PropertyDocumentType $type, PropertyDocumentType $otherType) {
    $second = listDocument($type, 'DOC-002');
    $third = listDocument($type, 'DOC-003');
    $first = listDocument($type, 'DOC-001');
    $draft = listDocument($type, null);
    $foreign = listDocument($otherType, 'OTHER-001');
    $expected = ['type' => $type->value, 'ids' => implode(',', [$first->id, $second->id, $third->id])];

    $page = Livewire::test($component)
        ->call('sort', 'document_number')
        ->set('selected', [$third->id, $draft->id, $first->id, $foreign->id, $second->id])
        ->call('printSelected');

    $page->assertHasNoErrors()->assertDispatched('open-pdf', function (string $event, array $params) use ($expected) {
        parse_str((string) parse_url($params['url'], PHP_URL_QUERY), $query);

        return parse_url($params['url'], PHP_URL_PATH) === parse_url(route('property-management.documents.batch-pdf'), PHP_URL_PATH)
            && $query == $expected;
    });
})->with('batch print lists');

it('refuses to print an empty selection', function (string $component) {
    Livewire::test($component)
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf');
})->with('batch print lists');

it('refuses to print more than 50 documents', function (string $component, PropertyDocumentType $type) {
    $ids = array_map(fn (int $number) => listDocument($type, sprintf('DOC-%03d', $number))->id, range(1, 51));

    Livewire::test($component)
        ->set('selected', $ids)
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf');
})->with('batch print lists');

it('never takes the selection over 50 when select all matching adds to it', function (string $component, PropertyDocumentType $type) {
    $earlier = listDocument($type, 'OLD-001', 'Pedro Penduko');
    foreach (range(1, 50) as $number) {
        listDocument($type, sprintf('DOC-%03d', $number), 'Ana Reyes');
    }

    $page = Livewire::test($component)
        ->set('selected', [$earlier->id])
        ->set('search', 'Ana')
        ->call('selectAllMatching');

    expect(selectedIds($page))->toHaveCount(50)->toContain($earlier->id);
    $page->assertDispatched('toast-show', fn (string $event, array $params) => $params['dataset']['variant'] === 'warning');
})->with('batch print lists');

it('never takes the selection over 50 when select page adds to it', function (string $component, PropertyDocumentType $type) {
    // Ascending by number, page one is DOC-001 and DOC-002; the other 49 are already selected.
    $ids = array_map(fn (int $number) => listDocument($type, sprintf('DOC-%03d', $number))->id, range(1, 51));
    $earlier = array_slice($ids, 2);

    $page = Livewire::test($component)
        ->set('perPage', 2)
        ->call('sort', 'document_number')
        ->set('selected', $earlier)
        ->call('selectPage');

    expect(selectedIds($page))->toHaveCount(50)->toContain(...$earlier);
    $page->assertDispatched('toast-show', fn (string $event, array $params) => $params['dataset']['variant'] === 'warning');
})->with('batch print lists');

it('clears the selection error along with the selection', function (string $component) {
    Livewire::test($component)
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->call('clearSelection')
        ->assertHasNoErrors('selected');
})->with('batch print lists');

it('prints only when the selected documents are within the batch line limit in total', function (string $component, PropertyDocumentType $type, PropertyDocumentType $otherType, int $overLimit, bool $allowed) {
    $first = listDocument($type, 'DOC-001');
    $second = listDocument($type, 'DOC-002');
    PropertyDocumentLines::factory()->for($first, 'document')->create();
    PropertyDocumentLines::factory()->count(PropertyDocumentList::MAX_BATCH_LINES - 1 + $overLimit)->for($second, 'document')->create();

    $page = Livewire::test($component)->set('selected', [$first->id, $second->id])->call('printSelected');

    if ($allowed) {
        $page->assertHasNoErrors()->assertDispatched('open-pdf');
    } else {
        $page->assertHasErrors('selected')->assertNotDispatched('open-pdf');
        expect($page->errors()->first('selected'))
            ->toBe(PropertyDocumentList::tooManyLinesMessage(PropertyDocumentList::MAX_BATCH_LINES + 1));
    }
})->with('batch print lists')->with([
    'exactly at the limit' => [0, true],
    'one line over' => [1, false],
]);

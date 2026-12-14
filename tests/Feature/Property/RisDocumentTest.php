<?php

use App\Enums\PaperSize;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\User;
use App\Services\Property\RisDocument;
use App\Services\Property\RisPanelSplitter;
use App\Support\PropertySettings;
use Illuminate\Support\Collection;
use Livewire\Livewire;

/**
 * An approved, issued RIS with 48 one-line items whose header and footer text
 * is long enough to wrap: signatory names and designations, Purpose, Division,
 * Office and (optionally) the entity name.
 */
function risWithHeaderAndFooterText(bool $long, ?Collection $items = null): Requisitions
{
    $text = fn (string $short, string $longText): string => $long ? $longText : $short;
    $items ??= risOverflowItems();

    $factory = Requisitions::factory()->approved();
    foreach ($items as $item) {
        $factory = $factory->withLine($item, 1);
    }

    $requisition = $factory->create([
        'requester_name' => $text('Jane Cruz', 'Dr. Maria Concepcion Dela Cruz-Santos Villanueva'),
        'requester_position' => $text('Nurse II', 'Supervising Administrative Officer and Head of Nursing Supplies'),
        'purpose' => $text('Ward supplies', str_repeat('For the replenishment of ward supplies of the Emergency Department during the holiday surge. ', 2)),
        'division' => $text('NSD', 'Nursing Service Division (NSD) - Emergency, Trauma and Critical Care Services Cluster'),
        'office' => $text('EU', 'Emergency Unit (EU) - Adult and Pediatric Trauma and Resuscitation Section'),
        'approved_by_name' => $text('Mark Reyes', 'Dr. Francisco Emmanuel Bartolome-Macaraeg Jr.'),
        'approved_by_designation' => $text('Chief', 'Chief Administrative Officer, Hospital Operations and Patient Support Services'),
    ]);

    StockIssuances::factory()->for($requisition, 'requisition')->create([
        'released_by' => $text('Sam Lee', 'Ma. Teresita Guadalupe Evangelista-Dimaculangan'),
        'released_by_designation' => $text('Supply Officer', 'Supply Officer III, Materials Management and Property Section'),
        'received_by' => $text('Juan Ong', 'Engr. Juan Carlos Alessandro Pangilinan-Concepcion'),
        'received_by_designation' => $text('Nurse I', 'Nurse I, Emergency Department Night Shift Ward Supplies Custodian'),
    ]);

    return $requisition->fresh();
}

/**
 * The 48 short, one-line items of risWithHeaderAndFooterText().
 *
 * @return Collection<int, InventoryItems>
 */
function risOverflowItems(): Collection
{
    return collect(range(1, 48))->map(fn (int $i) => InventoryItems::factory()->create(['item_code' => sprintf('OVF-%04d', $i), 'name' => "Short item {$i}"]));
}

/**
 * Pages in a rendered PDF, counted from its page objects ("/Type /Page", not "/Pages").
 */
function pdfPageCount(string $pdf): int
{
    return preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $pdf);
}

it('derives Stock Available from what was released and what usable stock covers', function (int $released, int $outstanding, int $usable, string $expected) {
    expect(RisDocument::stockAvailable($released, $outstanding, $usable))->toBe($expected);
})->with([
    'something was released' => [2, 0, 0, 'Yes'],
    'released with more still outstanding and no stock' => [1, 4, 0, 'Yes'],
    'usable stock exactly covers what is outstanding' => [0, 5, 5, 'Yes'],
    'usable stock exceeds what is outstanding' => [0, 5, 9, 'Yes'],
    'usable stock falls short of what is outstanding' => [0, 5, 4, 'No'],
    'nothing released and nothing outstanding' => [0, 0, 10, 'No'],
]);

it('maps the RIS header, lines and signatories from the requisition and its latest issuance', function () {
    $this->actingAs(User::factory()->create(['name' => 'Sam Custodian']));
    $this->travelTo('2026-11-20 08:00:00');

    $fan = InventoryItems::factory()->property()->create(['item_code' => 'EQP-0001', 'name' => 'Electric Fan 16"', 'unit' => 'unit', 'requires_expiry' => false]);
    $paper = InventoryItems::factory()->create(['item_code' => 'OFF-0042', 'name' => 'Bond Paper A4', 'unit' => 'ream', 'is_property' => false, 'requires_expiry' => false]);
    InventoryBatches::factory()->create(['inventory_item_id' => $fan->id, 'received_qty' => 5, 'remaining_qty' => 5, 'unit_cost' => '1196.11', 'expiration_date' => null]);
    InventoryBatches::factory()->create(['inventory_item_id' => $paper->id, 'received_qty' => 1, 'remaining_qty' => 1, 'unit_cost' => '250.00', 'expiration_date' => null]);

    $requisition = Requisitions::factory()->approved()
        ->withLine($fan, 2)
        ->withLine($paper, 3)
        ->create([
            'requester_name' => 'Jane Requester',
            'requester_position' => 'Nurse II',
            'purpose' => 'Fans for the ER',
            'submitted_at' => '2026-11-18 10:00:00',
            'ris_number' => '26102455',
            'fund_cluster' => '01 - Regular Agency Fund',
            'division' => 'Nursing Service Division (NSD)',
            'office' => 'Emergency Unit (EU)',
            'rc_code' => 'RC-11',
            'approved_by_name' => 'Mark Approver',
            'approved_by_designation' => 'Chief Administrative Officer',
            'approved_on' => '2026-11-19',
        ])
        ->load('items');
    [$fanLine, $paperLine] = $requisition->items->all();

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('openRequest', $requisition->id)
        ->set("releaseForm.release.{$paperLine->id}", 0)
        ->set("releaseForm.units.{$fanLine->id}.0.brand", 'Asahi')
        ->set("releaseForm.units.{$fanLine->id}.0.model", 'EF-1600')
        ->set("releaseForm.units.{$fanLine->id}.0.serial_number", 'SN-0001')
        ->set("releaseForm.units.{$fanLine->id}.1.serial_number", 'SN-0002')
        ->set("releaseForm.issue_remarks.{$paperLine->id}", 'To follow')
        ->call('release')
        ->assertHasNoErrors();

    StockIssuances::factory()->for($requisition, 'requisition')->create([
        'released_by' => 'Later Custodian',
        'released_by_designation' => 'Supply Officer III',
        'received_by' => 'Juan Receiver',
        'received_by_designation' => 'Nurse I',
        'released_at' => '2026-11-25 14:00:00',
    ]);

    $document = RisDocument::for($requisition->fresh());

    expect($document)
        ->fund_cluster->toBe('01 - Regular Agency Fund')
        ->division->toBe('Nursing Service Division (NSD)')
        ->office->toBe('Emergency Unit (EU)')
        ->rc_code->toBe('RC-11')
        ->ris_number->toBe('26102455')
        ->purpose->toBe('Fans for the ER')
        ->paper_size->toBe('a4');

    expect($document['ris_date']->toDateString())->toBe('2026-11-19');

    expect($document['lines'])->toBe([
        [
            'stock_no' => 'EQP-0001', 'unit' => 'unit', 'description' => 'Electric Fan 16"', 'quantity' => 2,
            'stock_available' => 'Yes', 'issue_qty' => 2, 'remarks' => null,
            'units' => [
                ['brand' => 'Asahi', 'model' => 'EF-1600', 'serial_number' => 'SN-0001'],
                ['brand' => null, 'model' => null, 'serial_number' => 'SN-0002'],
            ],
        ],
        [
            'stock_no' => 'OFF-0042', 'unit' => 'ream', 'description' => 'Bond Paper A4', 'quantity' => 3,
            'stock_available' => 'No', 'issue_qty' => 0, 'remarks' => 'To follow', 'units' => [],
        ],
    ]);

    expect([
        'requested_by' => [$document['requested_by']['name'], $document['requested_by']['designation'], $document['requested_by']['date']->toDateString()],
        'approved_by' => [$document['approved_by']['name'], $document['approved_by']['designation'], $document['approved_by']['date']->toDateString()],
        'issued_by' => [$document['issued_by']['name'], $document['issued_by']['designation'], $document['issued_by']['date']->toDateString()],
        'received_by' => [$document['received_by']['name'], $document['received_by']['designation'], $document['received_by']['date']->toDateString()],
    ])->toBe([
        'requested_by' => ['Jane Requester', 'Nurse II', '2026-11-18'],
        'approved_by' => ['Mark Approver', 'Chief Administrative Officer', '2026-11-19'],
        'issued_by' => ['Later Custodian', 'Supply Officer III', '2026-11-25'],
        'received_by' => ['Juan Receiver', 'Nurse I', '2026-11-25'],
    ]);
});

it('streams the RIS as an inline PDF', function () {
    $this->actingAs(User::factory()->create());
    $requisition = Requisitions::factory()->approved()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['ris_number' => '26102455']);

    $this->get(route('requisitions.ris', $requisition))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=RIS-26102455.pdf');
});

it('streams the RIS of a pending requisition with no RIS number, named after its request number', function () {
    $this->actingAs(User::factory()->create());
    $requisition = Requisitions::factory()->pending()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['request_number' => 'REQ-2026-0001']);

    $this->get(route('requisitions.ris', $requisition))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename=RIS-req-2026-0001.pdf');
});

it('prints the RIS on landscape paper', function () {
    $this->actingAs(User::factory()->create());
    $requisition = Requisitions::factory()->approved()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create();

    $response = $this->get(route('requisitions.ris', $requisition));

    preg_match('#/MediaBox \[([^\]]+)\]#', $response->getContent(), $mediaBox);

    // A4 landscape is 841.89 × 595.28 pt (width before height).
    expect($mediaBox[1] ?? null)->toBe('0.000 0.000 841.890 595.280');
});

it('fits a short requisition on a single half-sheet panel', function () {
    $requisition = Requisitions::factory()->approved()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->withLine(InventoryItems::factory()->create(), 5)
        ->create();

    $document = RisDocument::for($requisition);

    expect($document['panels'])->toHaveCount(1)
        ->and($document['panels'][0])
        ->number->toBe(1)
        ->count->toBe(1)
        ->is_last->toBeTrue()
        ->lines->toBe($document['lines']);
});

it('continues an overflowing requisition on further panels without splitting or reordering lines', function (int $lineCount, int $nameLength) {
    $factory = Requisitions::factory()->approved();
    foreach (range(1, $lineCount) as $i) {
        $name = str_pad("Item {$i} ", $nameLength, 'x');
        $factory = $factory->withLine(InventoryItems::factory()->create(['name' => $name]), $i);
    }
    $requisition = $factory->create();

    $document = RisDocument::for($requisition);

    $count = count($document['panels']);
    expect($count)->toBeGreaterThan(1)
        ->and(array_column($document['panels'], 'number'))->toBe(range(1, $count))
        ->and(array_unique(array_column($document['panels'], 'count')))->toBe([$count])
        ->and(array_column($document['panels'], 'is_last'))->toBe([...array_fill(0, $count - 1, false), true])
        ->and(array_merge(...array_column($document['panels'], 'lines')))->toBe($document['lines']);

    foreach ($document['panels'] as $panel) {
        expect($panel['lines'])->not->toBeEmpty();
    }
})->with([
    'many short lines' => [40, 20],
    'a few lines with long descriptions' => [12, 220],
]);

it('leaves at least one blank row on the last panel for NOTHING FOLLOWS when the lines fill a panel', function (int $offsetFromCapacity) {
    $shortLine = ['stock_no' => 'INV-0001', 'unit' => 'pc', 'description' => 'Short item', 'quantity' => 1, 'stock_available' => 'Yes', 'issue_qty' => 0, 'remarks' => null, 'units' => []];
    $linesPerPanel = intdiv(
        RisPanelSplitter::itemAreaHeight(PaperSize::A4),
        RisPanelSplitter::lineHeight($shortLine, RisPanelSplitter::panelWidth(PaperSize::A4)),
    );
    $factory = Requisitions::factory()->approved();
    foreach (range(1, $linesPerPanel + $offsetFromCapacity) as $i) {
        $factory = $factory->withLine(InventoryItems::factory()->create(['item_code' => sprintf('INV-%04d', $i), 'name' => "Short item {$i}"]), 1);
    }
    $requisition = $factory->create();

    $document = RisDocument::for($requisition);

    $panels = $document['panels'];
    expect(array_column($panels, 'blank_rows'))->each->toBeGreaterThanOrEqual(0)
        ->and(end($panels)['blank_rows'])->toBeGreaterThanOrEqual(1)
        ->and(array_merge(...array_column($panels, 'lines')))->toBe($document['lines']);

    foreach ($panels as $panel) {
        expect($panel['lines'])->not->toBeEmpty();
    }
})->with([
    'one line short of a full panel' => [-1],
    'exactly a full panel' => [0],
    'one line past a full panel' => [1],
]);

it('gives a requisition with no lines a single panel with room for NOTHING FOLLOWS', function () {
    $requisition = Requisitions::factory()->approved()->create();

    $panels = RisDocument::for($requisition)['panels'];

    expect($panels)->toHaveCount(1)
        ->and($panels[0])
        ->lines->toBe([])
        ->is_last->toBeTrue()
        ->blank_rows->toBeGreaterThanOrEqual(1);
});

it('renders the header and page number on every panel and NOTHING FOLLOWS only once', function () {
    $factory = Requisitions::factory()->approved();
    foreach (range(1, 40) as $i) {
        $factory = $factory->withLine(InventoryItems::factory()->create(), 1);
    }
    $data = RisDocument::for($factory->create());
    $panelCount = count($data['panels']);

    $html = view('pdf.ris', $data)->render();

    expect($panelCount)->toBeGreaterThan(1)
        ->and(substr_count($html, 'REQUISITION AND ISSUE SLIP'))->toBe($panelCount)
        ->and(substr_count($html, '*** NOTHING FOLLOWS ***'))->toBe(1)
        ->and($html)->not->toMatch('/<td[^>]*colspan="8"[^>]*>\s*\*\*\* NOTHING FOLLOWS/');

    foreach (range(1, $panelCount) as $page) {
        expect($html)->toContain("Page {$page} of {$panelCount}");
    }
    expect($html)->not->toContain('Page '.($panelCount + 1).' of');
});

it('redirects a guest to the login page instead of serving the RIS', function () {
    $requisition = Requisitions::factory()->approved()->create();

    $this->get(route('requisitions.ris', $requisition))->assertRedirect(route('login'));
});

it('keeps a RIS with long wrapping header and footer text on one sheet per two panels', function (PaperSize $paperSize) {
    $this->actingAs(User::factory()->create());
    PropertySettings::setPaperSize($paperSize);
    PropertySettings::setEntityName('Gov. Benjamin T. Romualdez General Hospital and Schistosomiasis Center - Department of Health Eastern Visayas');
    $requisition = risWithHeaderAndFooterText(long: true);

    $panelCount = count(RisDocument::for($requisition)['panels']);
    $response = $this->get(route('requisitions.ris', $requisition))->assertOk();

    expect($panelCount)->toBeGreaterThan(2)
        ->and(pdfPageCount($response->getContent()))->toBe((int) ceil($panelCount / 2));
})->with([
    'A4' => [PaperSize::A4],
    'Letter' => [PaperSize::Letter],
]);

it('shrinks the item area when header and footer text wraps', function () {
    $items = risOverflowItems();
    $short = RisDocument::for(risWithHeaderAndFooterText(long: false, items: $items));
    $long = RisDocument::for(risWithHeaderAndFooterText(long: true, items: $items));

    expect($long['item_area_pt'])->toBeLessThan($short['item_area_pt'])
        ->and(count($long['panels']))->toBeGreaterThanOrEqual(count($short['panels']))
        ->and(array_merge(...array_column($long['panels'], 'lines')))->toBe($long['lines']);
});

<?php

use App\Enums\InventoryTransactionType;
use App\Livewire\Monitoring\Reports;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Services\Reports\Charts\SvgChart;
use App\Services\Reports\ReportPeriod;
use App\Support\PropertySettings;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

dataset('export formats', ['pdf', 'xlsx']);

test('a guest cannot download a report export', function (string $format) {
    $this->get(route('monitoring.reports.export', $format))->assertRedirect(route('login'));
})->with('export formats');

test('an inactive user cannot download a report export', function (string $format) {
    $this->actingAs(User::factory()->inactive()->create())
        ->get(route('monitoring.reports.export', $format))
        ->assertRedirect();
})->with('export formats');

test('an unknown export format is a 404', function () {
    $this->actingAs(User::factory()->create())->get('/monitoring/reports/export/php')->assertNotFound();
});

test('malformed filters are rejected, never a 500', function (array $query) {
    $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'xlsx'] + $query))
        ->assertStatus(302)
        ->assertSessionHasErrors();
})->with([
    'limit too big' => [['limit' => 100000]],
    'limit zero' => [['limit' => 0]],
    'limit text' => [['limit' => 'abc']],
    'expiring days huge' => [['expiring_days' => 99999]],
    'unknown section' => [['sections' => ['nope']]],
    'nested section' => [['sections' => [['a']]]],
    'group_by injection' => [['group_by' => 'day;drop table users']],
    'custom range over 3 years' => [['range' => 'custom', 'from' => '2000-01-01', 'to' => '2026-01-01']],
    'future to' => [['range' => 'custom', 'from' => '2026-01-01', 'to' => '2999-01-01']],
    'array range' => [['range' => ['x']]],
]);

test('an empty range parameter does not crash the export', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'xlsx', 'range' => '']))
        ->assertSuccessful();
});

test('xlsx cells never start a formula, whatever the name', function (string $payload) {
    $item = InventoryItems::factory()->create(['name' => $payload]);
    Suppliers::factory()->create(['name' => $payload]);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'xlsx', 'sections' => ['reorder-items', 'stock-by-location', 'top-issued', 'receiving-by-supplier', 'expiring']]));
    $response->assertSuccessful();

    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $book = IOFactory::load($path);

    foreach ($book->getAllSheets() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                expect($cell->getDataType())->not->toBe('f');
            }
        }
    }
    @unlink($path);
})->with(['=1+1', '+1+1', '-2+3', '@SUM(1)', "\t=1+1", "\r=1+1", '=cmd|\' /C calc\'!A0']);

test('svg chart labels cannot inject markup', function () {
    $svg = SvgChart::bars([['label' => '</text><script>alert(1)</script>"&', 'value' => 3]], '#000000');

    expect($svg)->not->toContain('<script')->and(simplexml_load_string($svg))->not->toBeFalse();
});

test('svg chart strips control characters so the xml stays valid', function () {
    $svg = SvgChart::bars([['label' => "bad\x00\x08name\u{FFFE}", 'value' => 1]], '#000000');

    expect(simplexml_load_string($svg))->not->toBeFalse();
});

test('the chart ellipsis is real UTF-8, not mojibake', function () {
    $svg = SvgChart::bars([['label' => str_repeat('A', 60), 'value' => 1]], '#000000');

    expect($svg)->not->toContain('â€¦')->and($svg)->toContain('…');
});

test('the pdf export escapes names and still renders', function () {
    InventoryItems::factory()->create(['name' => '<img src="http://169.254.169.254/x"> <b>x</b>']);

    $this->actingAs(User::factory()->create(['name' => '<script>x</script>']))
        ->get(route('monitoring.reports.export', 'pdf'))
        ->assertSuccessful()
        ->assertHeader('content-type', 'application/pdf');
});

test('every text cell in every sheet stays inert, whatever hostile value the data holds', function () {
    $payload = '=HYPERLINK("http://evil.test","x")';
    $user = User::factory()->create(['name' => '@evil']);

    $item = InventoryItems::factory()->create([
        'item_code' => '+'.$payload,
        'name' => $payload,
        'unit' => '-'.$payload,
        'requires_expiry' => true,
        'minimum_stock' => 50,
        'reorder_level' => 80,
        'is_active' => true,
    ]);
    $supplier = Suppliers::factory()->create(['name' => $payload]);
    $receipt = StockReceipts::factory()->create(['supplier_id' => $supplier->id, 'received_date' => now()->subDay()]);
    $location = StorageLocations::factory()->create(['name' => '@'.$payload]);

    $batch = InventoryBatches::factory()->create([
        'inventory_item_id' => $item->id,
        'stock_receipt_id' => $receipt->id,
        'storage_location_id' => $location->id,
        'batch_number' => "\t".$payload,
        'lot_number' => "\r".$payload,
        'received_qty' => 10,
        'remaining_qty' => 10,
        'received_at' => now()->subDay(),
        'manufactured_date' => today()->subYear()->toDateString(),
        'expiration_date' => today()->addDays(5)->toDateString(),
        'unit_cost' => 10,
    ]);

    InventoryTransactions::create([
        'inventory_item_id' => $item->id,
        'batch_id' => $batch->id,
        'user_id' => $user->id,
        'type' => InventoryTransactionType::Issuance,
        'quantity' => -3,
        'balance_after' => 7,
        'reference_type' => 'x',
        'reference_id' => 1,
    ]);

    $response = $this->actingAs($user)->get(route('monitoring.reports.export', 'xlsx'));
    $response->assertSuccessful();

    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $book = IOFactory::load($path);
    @unlink($path);

    $texts = 0;
    foreach ($book->getAllSheets() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                expect($cell->getDataType())->not->toBe('f');
                $value = (string) $cell->getValue();
                if (str_contains($value, 'HYPERLINK')) {
                    $texts++;
                    expect($value[0])->toBe("'");
                }
            }
        }
    }

    // item code, name and unit (reorder + expiring), supplier, location, batch, lot, top issued.
    expect($texts)->toBeGreaterThanOrEqual(8);
});

test('the export modal links only to the export route, with the base url set by the server', function () {
    $this->actingAs(User::factory()->create());
    $html = Livewire::withoutLazyLoading()->test(Reports::class)->html();

    expect($html)->not->toContain('x-html')->not->toContain('window.open');
    expect(preg_match_all('~reports[^a-z]{1,8}export[^a-z]{1,8}(pdf|xlsx)~', $html))->toBeGreaterThanOrEqual(2);
});

test('a tampered range on the reports page never reaches the export unvalidated', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'pdf', 'range' => '"><script>', 'sections' => ['x']]))
        ->assertSessionHasErrors(['range', 'sections.0']);
});

dataset('hostile entity names', [
    'formula' => '=HYPERLINK("http://evil.test","x")',
    'print codes' => '&P&N&"Arial,Bold"&G&&',
    'xml' => '</cp:coreProperties><x a="&amp;">]]> & <b>',
    'tab formula' => "\t+cmd|' /C calc'!A0",
]);

test('hostile entity and user names stay inert in the workbook, its properties and print footer', function (string $hostile) {
    PropertySettings::setEntityName($hostile);
    $user = User::factory()->create(['name' => $hostile]);
    InventoryItems::factory()->create(['name' => $hostile, 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);

    $response = $this->actingAs($user)->get(route('monitoring.reports.export', 'xlsx'));
    $response->assertSuccessful();

    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    file_put_contents($path, $response->streamedContent());

    // Loads cleanly: the XML is well formed and the XXE scanner does not trip.
    $book = IOFactory::load($path);
    expect($book->getProperties()->getCompany())->toBe($hostile)
        ->and($book->getProperties()->getCreator())->toBe($hostile);

    foreach ($book->getAllSheets() as $sheet) {
        // Footer carries only the (fixed) sheet name, with every & doubled; never user data.
        expect($sheet->getHeaderFooter()->getOddFooter())->not->toContain($hostile);

        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                expect($cell->getDataType())->not->toBe('f');
            }
        }
    }

    // Every part of the package is well-formed XML.
    $zip = new ZipArchive;
    $zip->open($path);
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
            expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse($name);
        }
    }
    $zip->close();
    @unlink($path);
})->with('hostile entity names');

test('the pdf header escapes the entity name', function () {
    PropertySettings::setEntityName('<script>alert(1)</script>');

    $html = view('pdf.reports', [
        'period' => ReportPeriod::fromInput('90'),
        'blocks' => [],
        'generatedBy' => 'x',
        'generatedAt' => now(),
        'logo' => null,
    ])->render();

    expect($html)->not->toContain('<script>alert(1)</script>')->toContain('&lt;script&gt;');
});

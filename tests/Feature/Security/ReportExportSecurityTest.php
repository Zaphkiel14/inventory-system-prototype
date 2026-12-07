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

/**
 * Opens an .xlsx download with ZipArchive and DOMDocument only, so the checks do not depend on the writer library.
 *
 * @return array{texts: list<string>, formulas: int, formulaTyped: int, parts: int}
 */
function securityInspectXlsx(string $binary): array
{
    $path = tempnam(sys_get_temp_dir(), 'rep');
    file_put_contents($path, $binary);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $texts = [];
    $formulas = 0;
    $formulaTyped = 0;
    $parts = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);

        if (! str_ends_with($name, '.xml') && ! str_ends_with($name, '.rels')) {
            continue;
        }

        $parts++;
        $dom = new DOMDocument;
        expect($dom->loadXML($zip->getFromIndex($i), LIBXML_NONET))->toBeTrue("{$name} is not well-formed XML");

        if (str_starts_with($name, 'xl/worksheets/')) {
            $formulas += $dom->getElementsByTagName('f')->length;

            foreach ($dom->getElementsByTagName('c') as $cell) {
                if (in_array($cell->getAttribute('t'), ['str', 'e'], true)) {
                    $formulaTyped++;
                }
            }
        }

        if ($name === 'xl/sharedStrings.xml' || str_starts_with($name, 'xl/worksheets/')) {
            foreach ($dom->getElementsByTagName('si') as $node) {
                $texts[] = $node->textContent;
            }
            foreach ($dom->getElementsByTagName('is') as $node) {
                $texts[] = $node->textContent;
            }
        }
    }

    $zip->close();
    @unlink($path);

    return ['texts' => $texts, 'formulas' => $formulas, 'formulaTyped' => $formulaTyped, 'parts' => $parts];
}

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

    $xlsx = securityInspectXlsx($response->streamedContent());

    expect($xlsx['formulas'])->toBe(0)->and($xlsx['formulaTyped'])->toBe(0);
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

    $xlsx = securityInspectXlsx($response->streamedContent());

    expect($xlsx['formulas'])->toBe(0)->and($xlsx['formulaTyped'])->toBe(0);

    $texts = 0;
    foreach ($xlsx['texts'] as $value) {
        if (str_contains($value, 'HYPERLINK')) {
            $texts++;
        }
    }

    // Distinct hostile strings (shared strings are de-duplicated): item code, name, unit, location, batch, lot.
    expect($texts)->toBeGreaterThanOrEqual(6);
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
    'control characters' => "bad\x00\x08\x0B name\u{FFFE}\u{FFFF}",
    'tab formula' => "\t+cmd|' /C calc'!A0",
]);

test('hostile entity and user names stay inert in the workbook and its properties', function (string $hostile) {
    PropertySettings::setEntityName($hostile);
    $user = User::factory()->create(['name' => $hostile]);
    InventoryItems::factory()->create(['name' => $hostile, 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);

    $response = $this->actingAs($user)->get(route('monitoring.reports.export', 'xlsx'));
    $response->assertSuccessful();

    // Every XML part (doc properties, styles, sheets) is well-formed and no cell is a formula.
    $xlsx = securityInspectXlsx($response->streamedContent());

    expect($xlsx['parts'])->toBeGreaterThan(3)->and($xlsx['formulas'])->toBe(0);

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

test('text that starts with a formula character is neutralised for CSV re-export', function () {
    InventoryItems::factory()->create(['name' => '=1+1', 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'xlsx', 'sections' => ['reorder-items']]));

    $texts = securityInspectXlsx($response->streamedContent())['texts'];

    expect($texts)->toContain("'=1+1");

    foreach ($texts as $text) {
        expect($text === '' || ! in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true))->toBeTrue("Text starts with a formula character: {$text}");
    }
});

/**
 * @return array<string, string> XML contents of the workbook, keyed by part name
 */
function securityXlsxParts(string $binary): array
{
    $path = tempnam(sys_get_temp_dir(), 'rep');
    file_put_contents($path, $binary);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $parts = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $parts[$zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
    }

    $zip->close();
    @unlink($path);

    return $parts;
}

test('data never becomes a link, an external reference, a macro or a header code', function () {
    $hostile = 'http://evil.test/x \\evil.test\share [1]Sheet!A1 &G&Z&F';
    PropertySettings::setEntityName($hostile);
    InventoryItems::factory()->create(['name' => $hostile, 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);
    Suppliers::factory()->create(['name' => 'mailto:x@evil.test']);

    $response = $this->actingAs(User::factory()->create(['name' => $hostile]))
        ->get(route('monitoring.reports.export', 'xlsx'));
    $response->assertSuccessful();

    $parts = securityXlsxParts($response->streamedContent());

    expect(implode(' ', array_keys($parts)))->not->toContain('externalLink')->not->toContain('vbaProject')->not->toContain('connections');

    $sheets = 0;

    foreach ($parts as $name => $xml) {
        expect($xml)->not->toContain('TargetMode="External"')->not->toContain('<hyperlink');

        if (preg_match('~^xl/worksheets/sheet\d+\.xml$~', $name)) {
            $sheets++;
            $dom = new DOMDocument;
            $dom->loadXML($xml, LIBXML_NONET);

            expect($dom->getElementsByTagName('oddFooter')->item(0)?->textContent)->toBe('&L&A&RPage &P of &N')
                ->and($dom->getElementsByTagName('oddHeader')->item(0)?->textContent ?? '')->toBe('');
        }
    }

    expect($sheets)->toBeGreaterThan(1);
});

test('invalid UTF-8 and oversized text leave a well-formed workbook', function () {
    $invalid = "bad\xC3\x28\xFF\xED\xA0\x80name";
    InventoryItems::factory()->create(['name' => '='.str_repeat('A', 40000), 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);

    $response = $this->actingAs(User::factory()->create(['name' => $invalid]))
        ->get(route('monitoring.reports.export', 'xlsx'));
    $response->assertSuccessful();

    $xlsx = securityInspectXlsx($response->streamedContent());

    $longest = collect($xlsx['texts'])->sortByDesc(fn (string $text): int => mb_strlen($text))->first();

    expect($xlsx['formulas'])->toBe(0)
        ->and(mb_strlen($longest))->toBeLessThanOrEqual(32767)
        ->and($longest)->toStartWith("'=AAA");
});

test('literal OOXML escapes in a name are not decoded into a formula character', function () {
    InventoryItems::factory()->create(['name' => '_x003D_1+1', 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'xlsx', 'sections' => ['reorder-items']]));

    // _x005F_ is the escaped underscore, so spreadsheet apps show the literal text.
    expect(securityInspectXlsx($response->streamedContent())['texts'])->toContain("'_x005F_x003D_1+1");
});

test('a lowercase OOXML escape cannot hide a leading formula character', function () {
    // Excel decodes _x003d_ to "=", which skips the apostrophe prefix and the writer's uppercase-only escape.
    InventoryItems::factory()->create(['name' => '_x003d_1+1', 'minimum_stock' => 50, 'reorder_level' => 80, 'is_active' => true]);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => 'xlsx', 'sections' => ['reorder-items']]));

    expect(securityInspectXlsx($response->streamedContent())['texts'])->toContain("'_x003d_1+1");
});

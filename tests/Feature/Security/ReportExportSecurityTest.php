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
 * @return array{texts: list<string>, unsafeFormulas: int, formulaTyped: int, parts: int}
 */
function securityInspectXlsx(string $binary): array
{
    $path = tempnam(sys_get_temp_dir(), 'rep');
    file_put_contents($path, $binary);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $texts = [];
    $unsafeFormulas = 0;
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
            $unsafeFormulas += securityUnsafeFormulaCount($dom);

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

    return ['texts' => $texts, 'unsafeFormulas' => $unsafeFormulas, 'formulaTyped' => $formulaTyped, 'parts' => $parts];
}

/**
 * Counts formulas other than a column total: =SUM(X6:X{n}) in the cell just below row n, over numeric cells only.
 */
function securityUnsafeFormulaCount(DOMDocument $sheet): int
{
    $types = [];

    foreach ($sheet->getElementsByTagName('c') as $cell) {
        $types[$cell->getAttribute('r')] = $cell->getAttribute('t');
    }

    $unsafe = 0;

    foreach ($sheet->getElementsByTagName('f') as $formula) {
        if (! preg_match('/^([B-Z])(\d+)$/', $formula->parentNode->getAttribute('r'), $matches)) {
            $unsafe++;

            continue;
        }

        [, $column, $row] = $matches;
        $last = (int) $row - 1;

        $isTotal = $last >= 6
            && $formula->attributes->length === 0
            && $formula->textContent === "SUM({$column}6:{$column}{$last})"
            && collect(range(6, $last))->every(fn (int $line): bool => in_array($types["{$column}{$line}"] ?? '', ['', 'n'], true));

        $unsafe += $isTotal ? 0 : 1;
    }

    return $unsafe;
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

    expect($xlsx['unsafeFormulas'])->toBe(0)->and($xlsx['formulaTyped'])->toBe(0);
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

    expect($xlsx['unsafeFormulas'])->toBe(0)->and($xlsx['formulaTyped'])->toBe(0);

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

    // Every XML part (doc properties, styles, sheets) is well-formed and the only formulas are column totals.
    $xlsx = securityInspectXlsx($response->streamedContent());

    expect($xlsx['parts'])->toBeGreaterThan(3)->and($xlsx['unsafeFormulas'])->toBe(0);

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

    expect($xlsx['unsafeFormulas'])->toBe(0)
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

/**
 * One supplier, location and issued item per name, so every name-driven bar chart has a point for it.
 *
 * @param  list<string>  $names
 */
function securitySeedChartData(array $names): User
{
    $user = User::factory()->create();

    foreach ($names as $index => $name) {
        // Explicit code: the unique(true) below forgets which codes faker already used.
        $item = InventoryItems::factory()->create(['name' => $name, 'item_code' => sprintf('INV-CHART-%03d', $index)]);
        $supplier = Suppliers::factory()->create(['name' => $name]);
        $quantity = 500 - $index;
        // The location factory draws from a small unique pool even when the name is given.
        fake()->unique(true);

        $batch = InventoryBatches::factory()->create([
            'inventory_item_id' => $item->id,
            'stock_receipt_id' => StockReceipts::factory()->create(['supplier_id' => $supplier->id, 'received_date' => now()->subDay()])->id,
            'storage_location_id' => StorageLocations::factory()->create(['name' => $name])->id,
            'received_qty' => $quantity,
            'remaining_qty' => $quantity,
            'received_at' => now()->subDay(),
            'manufactured_date' => today()->subYear()->toDateString(),
            'expiration_date' => today()->addYear()->toDateString(),
            'unit_cost' => 10,
        ]);

        InventoryTransactions::create([
            'inventory_item_id' => $item->id,
            'batch_id' => $batch->id,
            'user_id' => $user->id,
            'type' => InventoryTransactionType::Issuance,
            'quantity' => -$quantity,
            'balance_after' => 0,
            'reference_type' => 'x',
            'reference_id' => 1,
        ]);
    }

    return $user;
}

/**
 * @return array<string, DOMXPath> the chart parts of a workbook, keyed by chart title (which is also the sheet name)
 */
function securityCharts(array $parts): array
{
    $charts = [];

    foreach ($parts as $name => $xml) {
        if (! preg_match('~^xl/charts/chart\d+\.xml$~', $name)) {
            continue;
        }

        $dom = new DOMDocument;
        expect($dom->loadXML($xml, LIBXML_NONET))->toBeTrue("{$name} is not well-formed XML")
            ->and($dom->doctype)->toBeNull();

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('c', 'http://schemas.openxmlformats.org/drawingml/2006/chart');
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');

        $charts[$xpath->evaluate('string(//c:chart/c:title)')] = $xpath;
    }

    return $charts;
}

/**
 * @return list<string>
 */
function securityTexts(DOMXPath $xpath, string $query): array
{
    return array_values(array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($xpath->query($query))));
}

const SECURITY_NAMED_CHARTS = ['Receiving by supplier', 'Stock by location', 'Top issued items'];

function securityChartWorkbook(User $user): array
{
    $response = test()->actingAs($user)->get(route('monitoring.reports.export', 'xlsx'));
    $response->assertSuccessful();

    return securityXlsxParts($response->streamedContent());
}

test('hostile names stay plain text in chart xml and charts only read their own sheet', function () {
    $names = [
        '</c:v></c:pt><c:externalData r:id="rId9"/><c:v>',
        ']]><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]>&e;',
        '=HYPERLINK("http://evil.test","x")',
        "'Top issued items'!\$A\$1",
        '[1]Sheet1!A1 & <b>',
    ];

    $parts = securityChartWorkbook(securitySeedChartData($names));
    $charts = securityCharts($parts);

    expect($charts)->toHaveKeys(SECURITY_NAMED_CHARTS);

    foreach ($charts as $title => $xpath) {
        expect($xpath->query('//c:externalData')->length)->toBe(0)
            ->and($xpath->query('//c:f')->length)->toBeGreaterThan(0);

        foreach (securityTexts($xpath, '//c:f') as $reference) {
            expect($reference)->toMatch('~^\''.preg_quote($title, '~').'\'!\$[A-I]\$\d+(:\$[A-I]\$\d+)?$~');
        }
    }

    foreach (SECURITY_NAMED_CHARTS as $title) {
        $categories = securityTexts($charts[$title], '//c:cat//c:v');

        expect($categories)->toHaveCount(count($names))->toContain("'=HYPERLINK(\"http://evil.test\",\"x\")", $names[0], $names[1]);
    }

    foreach ($parts as $name => $xml) {
        expect($xml)->not->toContain('TargetMode="External"')
            ->and($name)->not->toContain('externalLink')->not->toContain('embeddings');
    }
});

test('workbook defined names are built from fixed sheet names, never from data', function () {
    $parts = securityChartWorkbook(securitySeedChartData(['=HYPERLINK("http://evil.test","x")', "x'!\$A\$1,evil"]));

    $dom = new DOMDocument;
    $dom->loadXML($parts['xl/workbook.xml'], LIBXML_NONET);

    $sheets = array_map(fn (DOMElement $sheet): string => $sheet->getAttribute('name'), iterator_to_array($dom->getElementsByTagName('sheet')));
    $definedNames = $dom->getElementsByTagName('definedName');

    expect($definedNames->length)->toBeGreaterThan(0);

    foreach ($definedNames as $definedName) {
        expect($definedName->getAttribute('name'))->toBeIn(['_xlnm.Print_Titles', '_xlnm._FilterDatabase'])
            ->and($definedName->textContent)->toMatch('~^\'?('.implode('|', array_map(fn (string $s): string => preg_quote($s, '~'), $sheets)).')\'?!\$?[A-Z]*\$?\d*(:\$?[A-Z]*\$?\d*)?$~');
    }
});

test('bar charts draw and cache no more than the first 25 rows', function () {
    $names = array_map(fn (int $i): string => sprintf('Capped %02d', $i), range(1, 30));

    $charts = securityCharts(securityChartWorkbook(securitySeedChartData($names)));

    foreach (SECURITY_NAMED_CHARTS as $title) {
        $xpath = $charts[$title];

        expect(securityTexts($xpath, '//c:cat//c:f'))->toBe(["'{$title}'!\$A\$6:\$A\$30"])
            ->and(securityTexts($xpath, '//c:val//c:f'))->toBe(["'{$title}'!\$B\$6:\$B\$30"])
            ->and(securityTexts($xpath, '//c:cat//c:v'))->toHaveCount(25)->not->toContain('Capped 26', 'Capped 30', 'Total')
            ->and(securityTexts($xpath, '//c:val//c:v'))->toHaveCount(25);
    }
});

test('chart category caches repeat the cell text exactly', function (string $name, array $others) {
    // With and without a second row, since the library flattens one-cell ranges differently.
    $charts = securityCharts(securityChartWorkbook(securitySeedChartData([$name, ...$others])));

    expect(securityTexts($charts['Top issued items'], '//c:cat//c:v')[0])->toBe($name);
})->with(['#1 Gauze pad', '"Quoted"', '10', 'TRUE'])->with(['one row' => [[]], 'two rows' => [['Gauze']]]);

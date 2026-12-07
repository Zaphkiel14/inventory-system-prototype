<?php

use App\Enums\InventoryTransactionType;
use App\Enums\ReportSection;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Support\PropertySettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    InventoryCategories::factory()->create();

    $this->supplier = Suppliers::factory()->create(['name' => 'Acme Supply']);
    $this->location = StorageLocations::factory()->create(['name' => 'Main Storage Room']);
    $this->item = InventoryItems::factory()->create([
        'name' => 'A4 Copy Paper',
        'minimum_stock' => 5,
        'reorder_level' => 20,
        'is_active' => true,
    ]);
});

function exportStockIn(int $qty, float $cost, CarbonInterface $at, ?Suppliers $supplier = null): InventoryBatches
{
    $receipt = StockReceipts::factory()->create([
        'supplier_id' => ($supplier ?? test()->supplier)->id,
        'received_by' => test()->user->id,
        'received_date' => $at,
    ]);

    $batch = InventoryBatches::factory()->create([
        'inventory_item_id' => test()->item->id,
        'stock_receipt_id' => $receipt->id,
        'storage_location_id' => test()->location->id,
        'received_qty' => $qty,
        'remaining_qty' => $qty,
        'received_at' => $at,
        'unit_cost' => $cost,
        'expiration_date' => null,
    ]);

    $row = new InventoryTransactions([
        'inventory_item_id' => $batch->inventory_item_id,
        'batch_id' => $batch->id,
        'user_id' => test()->user->id,
        'type' => InventoryTransactionType::Receipt,
        'quantity' => $qty,
        'balance_after' => 0,
        'reference_type' => 'test',
        'reference_id' => 1,
    ]);
    $row->created_at = $at;
    $row->save();

    return $batch;
}

function downloadedBody(TestResponse $response): string
{
    $base = $response->baseResponse;

    return match (true) {
        $base instanceof BinaryFileResponse => (string) file_get_contents($base->getFile()->getPathname()),
        $base instanceof StreamedResponse => $response->streamedContent(),
        default => (string) $response->getContent(),
    };
}

function loadSpreadsheet(TestResponse $response): Spreadsheet
{
    $path = (string) tempnam(sys_get_temp_dir(), 'report-test-');
    file_put_contents($path, downloadedBody($response));

    try {
        return (new Xlsx)->load($path);
    } finally {
        @unlink($path);
    }
}

/**
 * Inline strings are read back as rich text, and dates as serial numbers.
 */
function cellValue(Cell $cell): mixed
{
    $value = $cell->getValue();

    return match (true) {
        $value instanceof RichText => $value->getPlainText(),
        is_numeric($value) && Date::isDateTime($cell) => Date::excelToDateTimeObject($value)->format('M j, Y'),
        default => $value,
    };
}

/**
 * Read the xlsx download back into rows per sheet, keeping blank rows so the
 * list index is the spreadsheet row number minus one. Dates come back as strings.
 *
 * @return array<string, list<list<mixed>>>
 */
function loadWorkbook(TestResponse $response): array
{
    $spreadsheet = loadSpreadsheet($response);
    $sheets = [];

    foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
        $rows = [];

        foreach ($sheet->getRowIterator() as $row) {
            $values = [];

            // Convert while iterating: a cell loses its style once the next one is fetched.
            foreach ($row->getCellIterator() as $cell) {
                $values[] = cellValue($cell);
            }

            $rows[] = $values;
        }

        $sheets[$sheet->getTitle()] = $rows;
    }

    $spreadsheet->disconnectWorksheets();

    return $sheets;
}

/**
 * Every non-empty value of a sheet, flattened.
 *
 * @param  list<list<mixed>>  $rows
 * @return Collection<int, mixed>
 */
function sheetValues(array $rows): Collection
{
    return collect($rows)->flatten()->filter(fn ($value) => $value !== null && $value !== '')->values();
}

/**
 * The non-empty cells of one spreadsheet row (1-based).
 *
 * @param  list<list<mixed>>  $rows
 * @return list<mixed>
 */
function sheetRow(array $rows, int $number): array
{
    return collect($rows[$number - 1] ?? [])->filter(fn ($value) => $value !== null && $value !== '')->values()->all();
}

function exportRoute(string $format, array $query = []): string
{
    return route('monitoring.reports.export', ['format' => $format, ...$query]);
}

const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

test('the pdf export downloads with the period in its filename', function () {
    $response = $this->get(exportRoute('pdf', ['range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31']));

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload('inventory-report-2026-03-01_2026-03-31.pdf');

    expect(substr(downloadedBody($response), 0, 4))->toBe('%PDF');
});

test('the xlsx export downloads with the period in its filename', function () {
    $response = $this->get(exportRoute('xlsx', ['range' => '30']));

    $response->assertOk()
        ->assertHeader('content-type', XLSX_TYPE)
        ->assertDownload('inventory-report-2026-11-07_2026-12-06.xlsx');
});

test('the workbook starts with a Report Info sheet and has one sheet per section', function () {
    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30'])));

    $names = array_keys($workbook);

    expect($names[0])->toBe('Report Info')
        ->and($workbook['Report Info'][1][0])->toBe('Inventory Analytics Report')
        ->and($names)->toHaveCount(11);

    $info = sheetValues($workbook['Report Info'])->map(fn ($v) => (string) $v);

    expect($info)->toContain('Nov 7, 2026')
        ->and($info)->toContain('Dec 6, 2026')
        ->and($info)->toContain('Asia/Manila');
});

test('sections[] limits the sheets in the workbook', function () {
    exportStockIn(40, 10, now()->subDays(3));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['summary', 'receiving-by-supplier']])));

    expect(array_keys($workbook))->toHaveCount(3)
        ->and(array_keys($workbook)[0])->toBe('Report Info');

    $values = sheetValues(array_values($workbook)[2]);

    expect($values)->toContain('Acme Supply')
        ->and($values->contains(fn ($v) => $v == 40))->toBeTrue();
});

test('a custom range leaves out ledger rows outside it', function () {
    exportStockIn(7, 1, now()->setDate(2026, 3, 10));
    exportStockIn(500, 1, now()->setDate(2026, 4, 2));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', [
        'range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31', 'sections' => ['receiving-by-supplier'],
    ])));

    $values = sheetValues(array_values($workbook)[1]);

    expect($values->contains(fn ($v) => $v == 7))->toBeTrue()
        ->and($values->contains(fn ($v) => $v == 500 || $v == 507))->toBeFalse();
});

test('text starting with an equals sign is stored as a string, never a formula', function () {
    $evil = Suppliers::factory()->create(['name' => '=HYPERLINK("http://evil.test","click")']);
    exportStockIn(5, 1, now()->subDays(2), $evil);

    $response = $this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['receiving-by-supplier']]));
    $body = downloadedBody($response);

    $path = tempnam(sys_get_temp_dir(), 'report-test-');
    file_put_contents($path, $body);
    $zip = new ZipArchive;
    $zip->open($path);

    $formulas = 0;
    $text = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);

        if (str_starts_with($name, 'xl/worksheets/') || $name === 'xl/sharedStrings.xml') {
            $xml = $zip->getFromIndex($i);
            $formulas += substr_count($xml, '<f>') + substr_count($xml, '<f ');
            $text .= $xml;
        }
    }
    $zip->close();
    @unlink($path);

    expect($formulas)->toBe(0)
        ->and($text)->toContain('HYPERLINK');

    $workbook = loadWorkbook($response);

    expect(sheetValues(array_values($workbook)[1])->contains(fn ($v) => is_string($v) && str_contains($v, 'HYPERLINK')))->toBeTrue();
});

test('the export rejects invalid filters', function (array $query, string $field) {
    $this->get(exportRoute('xlsx', $query))->assertSessionHasErrors($field);
})->with([
    'custom without dates' => [['range' => 'custom'], 'from'],
    'from after to' => [['range' => 'custom', 'from' => '2026-03-31', 'to' => '2026-03-01'], 'from'],
    'to in the future' => [['range' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-07'], 'to'],
    'span over three years' => [['range' => 'custom', 'from' => '2022-01-01', 'to' => '2026-01-01'], 'to'],
    'unknown section' => [['sections' => ['not-a-section']], 'sections.0'],
    'limit zero' => [['limit' => 0], 'limit'],
    'limit over 100' => [['limit' => 101], 'limit'],
    'unknown group by' => [['group_by' => 'decade'], 'group_by'],
]);

test('an unknown export format is not found', function () {
    $this->get(exportRoute('csv'))->assertNotFound();
});

test('guests are redirected to login', function () {
    auth()->logout();

    $this->get(exportRoute('xlsx'))->assertRedirect(route('login'));
    $this->get(exportRoute('pdf'))->assertRedirect(route('login'));
});

test('an inactive user is signed out', function () {
    $this->user->forceFill(['is_active' => false])->save();

    $this->get(exportRoute('xlsx'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('every section sheet carries its title block and header row', function () {
    PropertySettings::setEntityName('Test District Hospital');
    exportStockIn(40, 10, now()->subDays(3));

    $workbook = array_values(loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30']))));

    foreach (ReportSection::cases() as $index => $section) {
        $rows = $workbook[$index + 1];

        expect($rows[0][0])->toBe('Test District Hospital')
            ->and($rows[1][0])->toBe('Inventory Analytics Report – '.$section->label())
            ->and((string) $rows[2][0])->toStartWith($section->isSnapshot() ? 'Snapshot as of' : 'Period:')
            ->and(sheetRow($rows, 4))->toBe([])
            ->and(sheetRow($rows, 5))->not->toBeEmpty();
    }
});

test('the summary sheet lists metrics with the change stored as a fraction', function () {
    exportStockIn(40, 10, now()->subDays(3));
    exportStockIn(20, 10, now()->subDays(40));

    $rows = array_values(loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['summary']]))))[1];

    $metrics = collect(array_slice($rows, 5))
        ->map(fn (array $row) => collect($row)->filter(fn ($v) => $v !== null && $v !== '')->values()->all())
        ->filter()
        ->keyBy(fn (array $row) => $row[0]);

    expect(sheetRow($rows, 5))->toBe(['Metric', 'Value', 'vs previous period'])
        ->and($metrics['Units received'][1])->toEqual(40)
        ->and($metrics['Units received'][2])->toEqual(1.0)
        ->and($metrics['Stock value'][1])->toEqual(600);
});

test('numbers are stored as numeric cells and number-like names stay text', function () {
    $supplier = Suppliers::factory()->create(['name' => '1E5']);
    exportStockIn(40, 10, now()->subDays(3), $supplier);

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['receiving-by-supplier']])));

    // Supplier, value received, units, purchased value, donated value, deliveries.
    $row = array_values($workbook)[1][5];

    expect($row[0])->toBe('1E5')
        ->and($row[1])->not->toBeString()->toEqual(400)
        ->and($row[2])->not->toBeString()->toEqual(40)
        ->and($row[5])->not->toBeString()->toEqual(1);
});

test('only sheets with rows get an autofilter on their table', function () {
    exportStockIn(40, 10, now()->subDays(3));

    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', [
        'range' => '30', 'sections' => ['receiving-by-supplier', 'expiring'],
    ])));

    expect($spreadsheet->getSheetByName(ReportSection::ReceivingBySupplier->label())->getAutoFilter()->getRange())->toBe('A5:F6')
        ->and($spreadsheet->getSheetByName(ReportSection::Expiring->label())->getAutoFilter()->getRange())->toBe('');

    $spreadsheet->disconnectWorksheets();
});

test('every xml part in the xlsx is well-formed', function () {
    exportStockIn(40, 10, now()->subDays(3));

    $path = tempnam(sys_get_temp_dir(), 'report-test-');
    file_put_contents($path, downloadedBody($this->get(exportRoute('xlsx', ['range' => '30']))));

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $parts = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);

        if (! str_ends_with($name, '.xml') && ! str_ends_with($name, '.rels')) {
            continue;
        }

        $parts++;
        expect((new DOMDocument)->loadXML($zip->getFromIndex($i), LIBXML_NONET))->toBeTrue("{$name} is not well-formed XML");
    }

    $zip->close();
    @unlink($path);

    expect($parts)->toBeGreaterThan(5);
});

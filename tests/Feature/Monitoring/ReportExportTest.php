<?php

use App\Enums\AdjustmentType;
use App\Enums\InventoryTransactionType;
use App\Enums\ReportSection;
use App\Enums\RequisitionStatus;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\Requisitions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Support\PropertySettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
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

function loadSpreadsheet(TestResponse $response, bool $withCharts = false): Spreadsheet
{
    $path = (string) tempnam(sys_get_temp_dir(), 'report-test-');
    file_put_contents($path, downloadedBody($response));

    try {
        return (new Xlsx)->setIncludeCharts($withCharts)->load($path);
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

/**
 * Every formula in the workbook, keyed by sheet title and then cell.
 *
 * @return array<string, array<string, string>>
 */
function workbookFormulas(Spreadsheet $spreadsheet): array
{
    $formulas = [];

    foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                    $formulas[$sheet->getTitle()][$cell->getCoordinate()] = (string) $cell->getValue();
                }
            }
        }
    }

    return $formulas;
}

/**
 * The SUM formulas of a totals row under $rows data rows starting in row 6.
 *
 * @param  list<string>  $columns
 * @return array<string, string>
 */
function totalsFormulas(array $columns, int $rows): array
{
    return collect($columns)
        ->mapWithKeys(fn (string $column) => [$column.(6 + $rows) => "=SUM({$column}6:{$column}".(5 + $rows).')'])
        ->all();
}

function sectionSheet(Spreadsheet $spreadsheet, ReportSection $section): Worksheet
{
    return $spreadsheet->getSheetByNameOrThrow(mb_substr($section->label(), 0, 31));
}

/**
 * The only chart on a section sheet, with sheet-name quoting removed from its ranges.
 *
 * @return array{type: ?string, direction: ?string, categories: list<string>, values: list<string>}
 */
function sectionChart(Spreadsheet $spreadsheet, ReportSection $section): array
{
    $sheet = sectionSheet($spreadsheet, $section);

    expect($sheet->getChartCount())->toBe(1, "{$section->value} should have one chart");

    $groups = $sheet->getChartCollection()[0]->getPlotArea()->getPlotGroup();

    expect($groups)->toHaveCount(1);

    $range = fn ($source): string => str_replace("'", '', (string) $source->getDataSource());

    return [
        'type' => $groups[0]->getPlotType(),
        'direction' => $groups[0]->getPlotDirection(),
        'categories' => array_values(array_map($range, $groups[0]->getPlotCategories())),
        'values' => array_values(array_map($range, $groups[0]->getPlotValues())),
    ];
}

function chartRange(ReportSection $section, string $column, int $last): string
{
    return mb_substr($section->label(), 0, 31)."!\${$column}\$6:\${$column}\${$last}";
}

/** One row of data for every section that gets a totals row or a chart. */
function seedEveryReportSection(): void
{
    $batch = exportStockIn(40, 10, now()->subDays(3));
    $batch->update(['expiration_date' => today()->addDays(10)]);

    $issue = new InventoryTransactions([
        'inventory_item_id' => $batch->inventory_item_id,
        'batch_id' => $batch->id,
        'user_id' => test()->user->id,
        'type' => InventoryTransactionType::Issuance,
        'quantity' => -4,
        'balance_after' => 36,
        'reference_type' => 'test',
        'reference_id' => 2,
    ]);
    $issue->created_at = now()->subDays(2);
    $issue->save();

    // The rarer type and status come first in their enums, so sorting by count has to reorder them.
    foreach ([[AdjustmentType::CountCorrection, 1], [AdjustmentType::Loss, 3]] as [$type, $count]) {
        InventoryAdjustments::factory()->count($count)->create([
            'batch_id' => $batch->id,
            'user_id' => test()->user->id,
            'type' => $type,
        ]);
    }

    Requisitions::factory()->create(['status' => RequisitionStatus::cases()[0]]);
    Requisitions::factory()->count(3)->create(['status' => RequisitionStatus::cases()[1]]);
}

/** Six daily movement rows: Dec 1 to Dec 6. */
const SIX_DAYS = ['range' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-06', 'group_by' => 'day'];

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
    $spreadsheet = loadSpreadsheet($response);

    // The totals row holds the only formulas allowed in the workbook.
    expect(workbookFormulas($spreadsheet))->toBe([
        ReportSection::ReceivingBySupplier->label() => totalsFormulas(['B', 'C', 'D', 'E', 'F'], 1),
    ]);

    $spreadsheet->disconnectWorksheets();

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

test('summable sheets end in a totals row and hold no other formulas', function () {
    seedEveryReportSection();

    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', SIX_DAYS)));

    $expected = [
        [ReportSection::Movement, ['B', 'C', 'D'], 6],
        [ReportSection::StockHealth, ['B'], 4],
        [ReportSection::ReceivingBySupplier, ['B', 'C', 'D', 'E', 'F'], 1],
        [ReportSection::StockByLocation, ['B', 'C'], 1],
        [ReportSection::TopIssued, ['B'], 1],
        [ReportSection::AdjustmentsByType, ['B', 'C'], 2],
        [ReportSection::RequisitionsByStatus, ['B'], 2],
        [ReportSection::Expiring, ['I'], 1],
    ];

    $formulas = workbookFormulas($spreadsheet);

    expect($formulas)->toHaveCount(count($expected));

    foreach ($expected as [$section, $columns, $rows]) {
        $sheet = sectionSheet($spreadsheet, $section);

        expect($formulas[$sheet->getTitle()])->toBe(totalsFormulas($columns, $rows))
            ->and(cellValue($sheet->getCell('A'.(6 + $rows))))->toBe('Total')
            ->and($sheet->getAutoFilter()->getRange())->toEndWith((string) (5 + $rows));
    }

    // Cached results, so viewers that don't recalculate still show the totals.
    expect(sectionSheet($spreadsheet, ReportSection::TopIssued)->getCell('B7')->getOldCalculatedValue())->toEqual(4)
        ->and(sectionSheet($spreadsheet, ReportSection::AdjustmentsByType)->getCell('B8')->getOldCalculatedValue())->toEqual(4);

    $spreadsheet->disconnectWorksheets();
});

test('each charted sheet has one chart over its own data rows', function () {
    seedEveryReportSection();

    $response = $this->get(exportRoute('xlsx', SIX_DAYS));
    $spreadsheet = loadSpreadsheet($response, withCharts: true);

    expect(sectionChart($spreadsheet, ReportSection::Movement))->toMatchArray([
        'type' => 'lineChart',
        'categories' => array_fill(0, 3, chartRange(ReportSection::Movement, 'A', 11)),
        'values' => array_map(fn (string $column) => chartRange(ReportSection::Movement, $column, 11), ['B', 'C', 'D']),
    ]);

    expect(sectionChart($spreadsheet, ReportSection::StockHealth))->toMatchArray([
        'type' => 'doughnutChart',
        'categories' => [chartRange(ReportSection::StockHealth, 'A', 9)],
        'values' => [chartRange(ReportSection::StockHealth, 'B', 9)],
    ]);

    $bars = [
        [ReportSection::ReceivingBySupplier, 6],
        [ReportSection::StockByLocation, 6],
        [ReportSection::TopIssued, 6],
        [ReportSection::AdjustmentsByType, 7],
        [ReportSection::RequisitionsByStatus, 7],
    ];

    foreach ($bars as [$section, $last]) {
        expect(sectionChart($spreadsheet, $section))->toBe([
            'type' => 'barChart',
            'direction' => 'bar',
            'categories' => [chartRange($section, 'A', $last)],
            'values' => [chartRange($section, 'B', $last)],
        ]);
    }

    expect($spreadsheet->getSheetByName('Report Info')->getChartCount())->toBe(0);

    foreach ([ReportSection::Summary, ReportSection::ReorderItems, ReportSection::Expiring] as $section) {
        expect(sectionSheet($spreadsheet, $section)->getChartCount())->toBe(0);
    }

    $spreadsheet->disconnectWorksheets();

    // The reader renames charts after their file, so the names are checked in the drawing parts.
    $path = (string) tempnam(sys_get_temp_dir(), 'report-test-');
    file_put_contents($path, downloadedBody($response));

    $zip = new ZipArchive;
    $zip->open($path);

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        if (preg_match('#^xl/drawings/drawing\d+\.xml$#', $zip->getNameIndex($i))) {
            preg_match_all('/name="(chart-[^"]+)"/', $zip->getFromIndex($i), $matches);
            array_push($names, ...$matches[1]);
        }
    }
    $zip->close();
    @unlink($path);

    expect($names)->toEqualCanonicalizing([
        'chart-movement', 'chart-stock-health', 'chart-receiving-by-supplier', 'chart-stock-by-location',
        'chart-top-issued', 'chart-adjustments-by-type', 'chart-requisitions-by-status',
    ]);
});

test('adjustment and requisition rows are ordered by count', function () {
    seedEveryReportSection();

    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', SIX_DAYS)));

    $adjustments = sectionSheet($spreadsheet, ReportSection::AdjustmentsByType);
    $requisitions = sectionSheet($spreadsheet, ReportSection::RequisitionsByStatus);

    expect(cellValue($adjustments->getCell('A6')))->toBe(AdjustmentType::Loss->label())
        ->and(cellValue($adjustments->getCell('B6')))->toEqual(3)
        ->and(cellValue($requisitions->getCell('A6')))->toBe(RequisitionStatus::cases()[1]->label())
        ->and(cellValue($requisitions->getCell('B6')))->toEqual(3);

    $spreadsheet->disconnectWorksheets();
});

test('a bar chart covers only the top 25 rows while the table and total keep them all', function () {
    // Values 1 to 30, created in an order that is neither ascending nor descending.
    foreach (range(0, 29) as $i) {
        $value = ($i * 7) % 30 + 1;
        exportStockIn($value, 1, now()->subDays(2), Suppliers::factory()->create(['name' => "Supplier {$value}"]));
    }

    $section = ReportSection::ReceivingBySupplier;
    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => [$section->value]])), withCharts: true);
    $sheet = sectionSheet($spreadsheet, $section);

    expect(sectionChart($spreadsheet, $section))->toMatchArray([
        'categories' => [chartRange($section, 'A', 30)],
        'values' => [chartRange($section, 'B', 30)],
    ]);

    $charted = array_map(fn (int $row) => (int) $sheet->getCell("B{$row}")->getValue(), range(6, 30));

    expect($charted)->toBe(range(30, 6))
        ->and(cellValue($sheet->getCell('A35')))->toBe('Supplier 1')
        ->and($sheet->getCell('B36')->getValue())->toBe('=SUM(B6:B35)')
        ->and($sheet->getCell('B36')->getOldCalculatedValue())->toEqual(465);

    $spreadsheet->disconnectWorksheets();
});

test('empty sections get no chart, and sheets without rows get no totals row', function () {
    $this->item->update(['is_active' => false]);

    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', SIX_DAYS)), withCharts: true);

    foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
        expect($sheet->getChartCount())->toBe(0, "{$sheet->getTitle()} should have no chart");
    }

    // Movement and stock health always list their rows, even when every figure is zero.
    expect(array_keys(workbookFormulas($spreadsheet)))->toBe([
        ReportSection::Movement->label(),
        ReportSection::StockHealth->label(),
    ]);

    foreach ([ReportSection::ReceivingBySupplier, ReportSection::StockByLocation, ReportSection::TopIssued, ReportSection::Expiring] as $section) {
        expect(sectionSheet($spreadsheet, $section)->getHighestDataRow())->toBe(5);
    }

    $spreadsheet->disconnectWorksheets();
});

test('every section sheet repeats its header row when printed', function () {
    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', ['range' => '30'])));

    foreach (ReportSection::cases() as $section) {
        expect(sectionSheet($spreadsheet, $section)->getPageSetup()->getRowsToRepeatAtTop())->toEqual([5, 5]);
    }

    $spreadsheet->disconnectWorksheets();
});

test('a limited section says in its subtitle that the totals cover only the rows shown', function (array $query, int $suppliers, int $shown) {
    foreach (range(1, $suppliers) as $value) {
        exportStockIn($value, 1, now()->subDays(2), Suppliers::factory()->create(['name' => "Supplier {$value}"]));
    }

    $section = ReportSection::ReceivingBySupplier;
    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => [$section->value], ...$query])));
    $sheet = sectionSheet($spreadsheet, $section);

    expect(cellValue($sheet->getCell('A3')))->toContain("Limited to {$shown} rows (totals cover the rows shown)")
        ->and($sheet->getCell('B'.(6 + $shown))->getValue())->toBe('=SUM(B6:B'.(5 + $shown).')');

    $spreadsheet->disconnectWorksheets();
})->with([
    'chosen limit' => [['limit' => 2], 3, 2],
    'built-in maximum' => [[], 101, 100],
]);

test('a section that is not capped carries no row limit note', function () {
    exportStockIn(40, 10, now()->subDays(3));

    $section = ReportSection::ReceivingBySupplier;
    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => [$section->value]])));

    expect(cellValue(sectionSheet($spreadsheet, $section)->getCell('A3')))->not->toContain('Limited to');

    $spreadsheet->disconnectWorksheets();
});

test('movement lines show point markers only on short series', function (string $from, int $points, string $marker) {
    exportStockIn(40, 10, now()->setDate(2026, 12, 3));

    $section = ReportSection::Movement;
    $spreadsheet = loadSpreadsheet($this->get(exportRoute('xlsx', [
        'range' => 'custom', 'from' => $from, 'to' => '2026-12-03', 'group_by' => 'day', 'sections' => [$section->value],
    ])), withCharts: true);

    expect(sectionChart($spreadsheet, $section))->toMatchArray([
        'type' => 'lineChart',
        'values' => array_map(fn (string $column) => chartRange($section, $column, 5 + $points), ['B', 'C', 'D']),
    ]);

    $series = sectionSheet($spreadsheet, $section)->getChartCollection()[0]->getPlotArea()->getPlotGroup()[0]->getPlotValues();

    foreach ($series as $line) {
        expect($line->getPointMarker())->toBe($marker);
    }

    $spreadsheet->disconnectWorksheets();
})->with([
    'one bucket' => ['2026-12-03', 1, 'circle'],
    'twelve buckets' => ['2026-11-22', 12, 'circle'],
    'thirteen buckets' => ['2026-11-21', 13, 'none'],
]);

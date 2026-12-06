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
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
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

/**
 * Read the xlsx download back into a spreadsheet.
 */
function loadWorkbook(TestResponse $response): Spreadsheet
{
    $base = $response->baseResponse;

    $contents = match (true) {
        $base instanceof BinaryFileResponse => file_get_contents($base->getFile()->getPathname()),
        $base instanceof StreamedResponse => $response->streamedContent(),
        default => $response->getContent(),
    };

    $path = tempnam(sys_get_temp_dir(), 'report-test-').'.xlsx';
    file_put_contents($path, $contents);

    try {
        return IOFactory::load($path);
    } finally {
        @unlink($path);
    }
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

    $base = $response->baseResponse;
    $body = $base instanceof BinaryFileResponse ? file_get_contents($base->getFile()->getPathname()) : ($base instanceof StreamedResponse ? $response->streamedContent() : $response->getContent());

    expect(substr($body, 0, 4))->toBe('%PDF');
});

test('the xlsx export downloads with the period in its filename', function () {
    $response = $this->get(exportRoute('xlsx', ['range' => '30']));

    $response->assertOk()
        ->assertHeader('content-type', XLSX_TYPE)
        ->assertDownload('inventory-report-2026-11-07_2026-12-06.xlsx');
});

test('the workbook starts with a Report Info sheet and has one sheet per section', function () {
    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30'])));

    $names = $workbook->getSheetNames();

    expect($names[0])->toBe('Report Info')
        ->and($workbook->getSheet(0)->getCell('B2')->getValue())->toBe('Inventory Analytics Report')
        ->and(count($names))->toBe(11);

    $info = collect($workbook->getSheetByName('Report Info')->toArray(null, true, true, false))->flatten()->filter()->map(fn ($v) => (string) $v);

    expect($info)->toContain('Nov 7, 2026')
        ->and($info)->toContain('Dec 6, 2026')
        ->and($info)->toContain('Asia/Manila');
});

test('sections[] limits the sheets in the workbook', function () {
    exportStockIn(40, 10, now()->subDays(3));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['summary', 'receiving-by-supplier']])));

    expect(count($workbook->getSheetNames()))->toBe(3)
        ->and($workbook->getSheetNames()[0])->toBe('Report Info');

    $supplierSheet = $workbook->getSheet(2);

    expect(collect($supplierSheet->toArray(null, true, false, false))->flatten())->toContain('Acme Supply')
        ->and(collect($supplierSheet->toArray(null, true, false, false))->flatten())->toContain(40);
});

test('a custom range leaves out ledger rows outside it', function () {
    exportStockIn(7, 1, now()->setDate(2026, 3, 10));
    exportStockIn(500, 1, now()->setDate(2026, 4, 2));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', [
        'range' => 'custom', 'from' => '2026-03-01', 'to' => '2026-03-31', 'sections' => ['receiving-by-supplier'],
    ])));

    $cells = collect($workbook->getSheet(1)->toArray(null, true, false, false))->flatten();

    expect($cells)->toContain(7)
        ->and($cells)->not->toContain(500)
        ->and($cells)->not->toContain(507);
});

test('text starting with an equals sign is never stored as a formula', function () {
    $evil = Suppliers::factory()->create(['name' => '=HYPERLINK("http://evil.test","click")']);
    exportStockIn(5, 1, now()->subDays(2), $evil);

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['receiving-by-supplier']])));
    $sheet = $workbook->getSheet(1);

    $found = false;
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            if (str_contains((string) $cell->getValue(), 'HYPERLINK')) {
                $found = true;
                expect($cell->isFormula())->toBeFalse()
                    ->and($cell->getDataType())->toBe('s')
                    ->and(str_starts_with((string) $cell->getValue(), '='))->toBeFalse();
            }
        }
    }

    expect($found)->toBeTrue();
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

test('every section sheet carries its title block, a header row and print setup', function () {
    PropertySettings::setEntityName('Test District Hospital');
    exportStockIn(40, 10, now()->subDays(3));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30'])));

    foreach (ReportSection::cases() as $index => $section) {
        $sheet = $workbook->getSheet($index + 1);

        expect($sheet->getCell('B1')->getValue())->toBe('Test District Hospital')
            ->and($sheet->getCell('B2')->getValue())->toBe('Inventory Analytics Report – '.$section->label())
            ->and((string) $sheet->getCell('B3')->getValue())->toStartWith($section->isSnapshot() ? 'Snapshot as of' : 'Period:')
            ->and(collect($sheet->rangeToArray('A5:L5', null, true, false)[0])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())->toBeTrue()
            ->and($sheet->getPageSetup()->getRowsToRepeatAtTop())->toBe([5, 5])
            ->and($sheet->getHeaderFooter()->getOddFooter())->toContain('Page &P of &N');
    }
});

test('every section sheet with data holds an Excel table starting on row 5', function () {
    exportStockIn(40, 10, now()->subDays(3));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['summary', 'movement', 'stock-health', 'receiving-by-supplier', 'stock-by-location']])));

    foreach (range(1, 5) as $index) {
        $sheet = $workbook->getSheet($index);
        $rowSix = collect($sheet->rangeToArray('A6:L6', null, true, false)[0])->filter(fn ($v) => $v !== null && $v !== '');

        expect($rowSix)->not->toBeEmpty()
            ->and($sheet->getTableCollection())->toHaveCount(1)
            ->and($sheet->getTableCollection()[0]->getRange())->toStartWith($sheet->getTableCollection()[0]->getRange()[0].'5:');
    }
});

test('the summary sheet lists metrics with the change stored as a fraction', function () {
    exportStockIn(40, 10, now()->subDays(3));
    exportStockIn(20, 10, now()->subDays(40));

    $workbook = loadWorkbook($this->get(exportRoute('xlsx', ['range' => '30', 'sections' => ['summary']])));
    $sheet = $workbook->getSheet(1);

    $header = collect($sheet->rangeToArray('A5:L5', null, true, false)[0])->filter()->values()->all();
    $rows = collect($sheet->rangeToArray('A6:L20', null, true, false))
        ->map(fn (array $row) => collect($row)->filter(fn ($v) => $v !== null && $v !== '')->values()->all())
        ->filter()
        ->keyBy(fn (array $row) => $row[0]);

    expect($header)->toBe(['Metric', 'Value', 'vs previous period'])
        ->and($rows['Units received'][1])->toBe(40)
        ->and($rows['Units received'][2])->toBe(1.0)
        ->and($rows['Stock value'][1])->toEqual(600);
});

<?php

use App\Enums\AuditAction;
use App\Enums\ExportColumnType;
use App\Enums\InventoryTransactionType;
use App\Enums\PropertyDocumentStatus;
use App\Livewire\Monitoring\AuditLogs as AuditLogsPage;
use App\Livewire\Monitoring\ExpirationMonitoring;
use App\Livewire\Monitoring\StockMonitoring;
use App\Livewire\Monitoring\StockReconciliation;
use App\Livewire\Monitoring\TransactionHistory;
use App\Livewire\PropertyManagement\PropertyRegister;
use App\Models\AuditLogs;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Services\Exports\TableWorkbook;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Asia/Manila'));

    $this->user = User::factory()->create(['name' => 'Jane Clerk']);
    $this->actingAs($this->user);

    $this->category = InventoryCategories::factory()->create(['name' => 'Medical', 'is_active' => true]);
    $this->location = StorageLocations::factory()->create(['name' => 'Main Storage Room']);
    $this->receipt = StockReceipts::factory()->create([
        'supplier_id' => Suppliers::factory()->create()->id,
        'received_by' => $this->user->id,
    ]);

    $this->pdfData = [];

    View::composer('pdf.monitoring-table', function ($composed): void {
        test()->pdfData = $composed->getData();
    });
});

/* ---------------------------------------------------------------------- */
/* Fixtures */
/* ---------------------------------------------------------------------- */

function exportItem(string $name, array $attributes = []): InventoryItems
{
    return InventoryItems::factory()->create([
        'name' => $name,
        'minimum_stock' => 5,
        'reorder_level' => 20,
        'is_active' => true,
        'requires_expiry' => false,
        ...$attributes,
    ]);
}

function exportBatch(InventoryItems $item, int $qty, array $attributes = []): InventoryBatches
{
    return InventoryBatches::factory()->create([
        'inventory_item_id' => $item->id,
        'stock_receipt_id' => test()->receipt->id,
        'storage_location_id' => test()->location->id,
        'received_qty' => $qty,
        'remaining_qty' => $qty,
        'unit_cost' => 2,
        'received_at' => now()->subMonths(6),
        'expiration_date' => null,
        ...$attributes,
    ]);
}

function exportLedger(InventoryBatches $batch, InventoryTransactionType $type, int $qty, CarbonInterface $at, ?User $by = null): void
{
    $row = new InventoryTransactions([
        'inventory_item_id' => $batch->inventory_item_id,
        'batch_id' => $batch->id,
        'user_id' => ($by ?? test()->user)->id,
        'type' => $type,
        'quantity' => $qty,
        'balance_after' => max(0, $qty),
        'reference_type' => 'test',
        'reference_id' => 1,
    ]);
    $row->created_at = $at;
    $row->save();
}

function exportAudit(string $reason, CarbonInterface $at, array $attributes = []): void
{
    $log = new AuditLogs([
        'user_id' => test()->user->id,
        'action' => AuditAction::Updated,
        'auditable_type' => (new Requisitions)->getMorphClass(),
        'auditable_id' => '999',
        'old_values' => ['fund_cluster' => '01'],
        'new_values' => ['fund_cluster' => '02'],
        'reason' => $reason,
        'subject_type' => AuditLogs::SUBJECT_REQUISITION,
        'subject_label' => 'RIS 999',
        ...$attributes,
    ]);
    $log->created_at = $at;
    $log->save();
}

/**
 * Each page with $count records in scope: its component, file slug, the column
 * that tells the rows apart, and that column's values in the page's default order.
 *
 * @return array{component: class-string, slug: string, column: string, expected: list<string>}
 */
function seedExportPage(string $page, int $count): array
{
    $numbers = $count === 0 ? [] : array_map(fn (int $i): string => sprintf('%02d', $i), range(1, $count));

    switch ($page) {
        case 'stock monitoring':
            foreach ($numbers as $n) {
                exportItem("Item {$n}");
            }

            return ['component' => StockMonitoring::class, 'slug' => 'stock-monitoring', 'column' => 'Item', 'expected' => array_map(fn (string $n) => "Item {$n}", $numbers)];

        case 'expiration monitoring':
            $item = exportItem('Alcohol', ['requires_expiry' => true]);

            foreach ($numbers as $n) {
                exportBatch($item, 10, ['batch_number' => "BAT-{$n}", 'expiration_date' => today()->addDays((int) $n)]);
            }

            return ['component' => ExpirationMonitoring::class, 'slug' => 'expiration-monitoring', 'column' => 'Batch No.', 'expected' => array_map(fn (string $n) => "BAT-{$n}", $numbers)];

        case 'transaction history':
            $batch = exportBatch(exportItem('Gauze'), 500);

            foreach ($numbers as $n) {
                exportLedger($batch, InventoryTransactionType::Receipt, (int) $n, now()->subMinutes(100 - (int) $n));
            }

            // Newest first.
            return ['component' => TransactionHistory::class, 'slug' => 'transaction-history', 'column' => 'Quantity', 'expected' => array_map(fn (string $n) => (string) (int) $n, array_reverse($numbers))];

        case 'stock reconciliation':
            foreach ($numbers as $n) {
                exportItem("Item {$n}");
            }

            return ['component' => StockReconciliation::class, 'slug' => 'stock-reconciliation', 'column' => 'Item', 'expected' => array_map(fn (string $n) => "Item {$n}", $numbers)];

        default:
            foreach ($numbers as $n) {
                exportAudit("Reason {$n}", now()->subMinutes(100 - (int) $n));
            }

            return ['component' => AuditLogsPage::class, 'slug' => 'audit-logs', 'column' => 'Reason', 'expected' => array_map(fn (string $n) => "Reason {$n}", array_reverse($numbers))];
    }
}

function exportPageTest(string $component): Testable
{
    return Livewire::withoutLazyLoading()->test($component);
}

function runExport(Testable $page, string $format): Testable
{
    return $page->call($format === 'pdf' ? 'exportPdf' : 'exportXlsx');
}

/**
 * One sheet of the downloaded workbook: the title block (rows 1-3) and the data
 * rows under the header in row 5, keyed by header. A closing Total row is kept
 * apart from the data rows.
 *
 * @return array{title: list<string>, headers: list<string>, rows: list<array<string, mixed>>, total: ?array<string, mixed>}
 */
function exportedSheet(Testable $page, int $index = 0): array
{
    $path = (string) tempnam(sys_get_temp_dir(), 'export-test-');
    file_put_contents($path, base64_decode($page->effects['download']['content']));

    try {
        $spreadsheet = IOFactory::load($path, readers: [IOFactory::READER_XLSX]);
    } finally {
        @unlink($path);
    }

    $cells = $spreadsheet->getSheet($index)->toArray(calculateFormulas: false, formatData: false);
    $spreadsheet->disconnectWorksheets();

    $headers = array_values(array_filter($cells[4], fn ($value) => $value !== null && $value !== ''));

    $rows = array_values(array_map(
        fn (array $row): array => array_combine($headers, array_slice($row, 0, count($headers))),
        array_slice($cells, 5),
    ));
    $total = $rows !== [] && $rows[array_key_last($rows)][$headers[0]] === 'Total' ? array_pop($rows) : null;

    return [
        'title' => array_map(fn (array $row): string => (string) $row[0], array_slice($cells, 0, 3)),
        'headers' => $headers,
        'rows' => $rows,
        'total' => $total,
    ];
}

/**
 * The values of one column, in the order the export lists them. Excel is read
 * from the downloaded file; PDF from the data handed to its view.
 *
 * @return list<string>
 */
function exportedColumn(Testable $page, string $format, string $column): array
{
    if ($format === 'xlsx') {
        return array_map(fn (array $row): string => (string) $row[$column], exportedSheet($page)['rows']);
    }

    $data = test()->pdfData;

    $index = array_search($column, array_column($data['sections'][0]['columns'], 'header'), true);

    return array_map(fn (array $row): string => (string) $row[$index], $data['sections'][0]['rows']);
}

dataset('export pages', ['stock monitoring', 'expiration monitoring', 'transaction history', 'stock reconciliation', 'audit logs']);
dataset('export formats', ['xlsx', 'pdf']);

/* ---------------------------------------------------------------------- */
/* Behaviour every page shares */
/* ---------------------------------------------------------------------- */

test('the export is named after the page and lists every row, not only the first page', function (string $page, string $format) {
    $fixture = seedExportPage($page, 30);

    $component = exportPageTest($fixture['component']);
    $component->call('setPage', 2);

    runExport($component, $format)->assertFileDownloaded(
        "{$fixture['slug']}-20260615-120000.{$format}",
        contentType: $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    );

    expect(exportedColumn($component, $format, $fixture['column']))->toBe($fixture['expected']);

    if ($format === 'pdf') {
        expect(base64_decode($component->effects['download']['content']))->toStartWith('%PDF');
    }
})->with('export pages')->with('export formats');

test('an export with nothing to list still downloads, with no data rows', function (string $page, string $format) {
    $fixture = seedExportPage($page, 0);

    $component = runExport(exportPageTest($fixture['component'])->set('search', 'nothing-like-this'), $format)
        ->assertFileDownloaded("{$fixture['slug']}-20260615-120000.{$format}");

    expect(exportedColumn($component, $format, $fixture['column']))->toBe([]);

    if ($format === 'xlsx') {
        expect(exportedSheet($component)['headers'])->toContain($fixture['column']);
    }
})->with('export pages')->with('export formats');

test('an export over the row limit is refused with a warning and no file', function (string $page, string $format) {
    $fixture = seedExportPage($page, 3);
    config(["exports.{$format}_max_rows" => 2]);
    config(['exports.page_limits' => []]);

    runExport(exportPageTest($fixture['component']), $format)
        ->assertNoFileDownloaded()
        ->assertDispatched('toast-show', fn (string $event, array $params) => $params['dataset']['variant'] === 'warning'
            && $params['slots']['heading'] === 'Too many rows to export');
})->with('export pages')->with('export formats');

test('an export of exactly the row limit downloads', function (string $page, string $format) {
    $fixture = seedExportPage($page, 3);
    config(["exports.{$format}_max_rows" => 3]);
    config(['exports.page_limits' => []]);

    $component = runExport(exportPageTest($fixture['component']), $format)->assertFileDownloaded();

    expect(exportedColumn($component, $format, $fixture['column']))->toHaveCount(3);
})->with('export pages')->with('export formats');

test('the default row limits are 10,000 for Excel and 1,000 for PDF', function () {
    expect(config('exports.xlsx_max_rows'))->toBe(10_000)
        ->and(config('exports.pdf_max_rows'))->toBe(1_000);
});

test('the export check reports the row count against the limit without making a file', function (string $page, string $format) {
    $fixture = seedExportPage($page, 3);
    $label = $format === 'pdf' ? 'PDF' : 'Excel';
    config(['exports.page_limits' => []]);

    config(["exports.{$format}_max_rows" => 2]);
    $component = exportPageTest($fixture['component']);

    expect($component->instance()->checkExport($format))->toBe(['allowed' => false, 'rows' => 3, 'limit' => 2, 'format' => $label]);

    config(["exports.{$format}_max_rows" => 3]);

    expect($component->instance()->checkExport($format))->toBe(['allowed' => true, 'rows' => 3, 'limit' => 3, 'format' => $label]);

    $component->call('checkExport', $format)
        ->assertNoFileDownloaded()
        ->assertNotDispatched('toast-show');
})->with('export pages')->with('export formats');

test('the export check refuses a format it does not know', function () {
    exportAudit('Reason', now());

    expect(exportPageTest(AuditLogsPage::class)->instance()->checkExport('csv')['allowed'])->toBeFalse();
});

test('the audit log pdf stops at 500 rows while its excel and the other pages keep the defaults', function () {
    expect(config('exports.page_limits.audit-logs.pdf'))->toBe(500);

    seedExportPage('audit logs', 3);
    config(['exports.page_limits.audit-logs.pdf' => 2]);

    $component = exportPageTest(AuditLogsPage::class);

    expect($component->instance()->checkExport('pdf'))->toMatchArray(['allowed' => false, 'limit' => 2])
        ->and($component->instance()->checkExport('xlsx'))->toMatchArray(['allowed' => true, 'limit' => 10_000]);

    // The server refuses the download too, for a client that skips the check.
    runExport($component, 'pdf')->assertNoFileDownloaded()->assertDispatched('toast-show');
    runExport($component, 'xlsx')->assertFileDownloaded();

    seedExportPage('stock monitoring', 3);

    expect(exportPageTest(StockMonitoring::class)->instance()->checkExport('pdf'))->toMatchArray(['allowed' => true, 'limit' => 1_000]);
});

test('the export menu checks the row count before it downloads', function () {
    exportAudit('Reason', now());

    exportPageTest(AuditLogsPage::class)
        ->assertSeeHtml("exportAs('pdf')")
        ->assertSeeHtml("exportAs('xlsx')")
        ->assertSeeHtml('$wire.checkExport(format)')
        ->assertSee('Too many rows to export');
});

/* ---------------------------------------------------------------------- */
/* Filters, search and sort, page by page */
/* ---------------------------------------------------------------------- */

test('the stock monitoring export follows the search, status, category and sort', function (string $format) {
    $office = InventoryCategories::factory()->create(['name' => 'Office', 'is_active' => true]);

    foreach ([['Glove Alpha', 100], ['Glove Bravo', 0], ['Glove Charlie', 3], ['Syringe', 0], ['Glove Office', 0]] as [$name, $qty]) {
        $item = exportItem($name);
        $item->inventoryCategory()->sync([$name === 'Glove Office' ? $office->id : test()->category->id]);

        if ($qty > 0) {
            exportBatch($item, $qty);
        }
    }

    $component = exportPageTest(StockMonitoring::class)
        ->set('search', 'glove')
        ->set('category', (string) $this->category->id)
        ->set('status', 'attention')
        ->call('sort', 'name');

    expect(exportedColumn(runExport($component, $format), $format, 'Item'))->toBe(['Glove Bravo', 'Glove Charlie']);

    $component->set('status', '')->call('sort', 'available');

    expect(exportedColumn(runExport($component, $format), $format, 'Item'))->toBe(['Glove Bravo', 'Glove Charlie', 'Glove Alpha']);
})->with('export formats');

test('the expiration export follows the search, status, location and sort', function (string $format) {
    $item = exportItem('Alcohol', ['requires_expiry' => true]);
    $coldRoom = StorageLocations::factory()->create(['name' => 'Cold Room']);

    exportBatch($item, 5, ['batch_number' => 'LOW', 'expiration_date' => today()->subDays(2)]);
    exportBatch($item, 50, ['batch_number' => 'HIGH', 'expiration_date' => today()->subDay()]);
    exportBatch($item, 20, ['batch_number' => 'FUTURE', 'expiration_date' => today()->addDays(20)]);
    exportBatch($item, 99, ['batch_number' => 'ELSEWHERE', 'expiration_date' => today()->subDay(), 'storage_location_id' => $coldRoom->id]);
    exportBatch(exportItem('Bandage', ['requires_expiry' => true]), 70, ['batch_number' => 'OTHER', 'expiration_date' => today()->subDay()]);

    $component = exportPageTest(ExpirationMonitoring::class)
        ->set('search', 'alcohol')
        ->set('status', 'expired')
        ->set('location', (string) $this->location->id)
        ->call('sort', 'remaining_qty')
        ->call('sort', 'remaining_qty');

    expect(exportedColumn(runExport($component, $format), $format, 'Batch No.'))->toBe(['HIGH', 'LOW']);

    $component->set('status', '')->call('sort', 'expiration_date')->call('sort', 'expiration_date');

    expect(exportedColumn(runExport($component, $format), $format, 'Batch No.'))->toBe(['FUTURE', 'HIGH', 'LOW']);
})->with('export formats');

test('the transaction history export follows the search, type, direction, user, range and order', function (string $format) {
    $other = User::factory()->create();
    $batch = exportBatch(exportItem('Gauze'), 500);

    exportLedger($batch, InventoryTransactionType::Receipt, 1, now()->subDays(3));
    exportLedger($batch, InventoryTransactionType::Receipt, 2, now()->subDays(2));
    exportLedger($batch, InventoryTransactionType::Issuance, -3, now()->subDays(2));
    exportLedger($batch, InventoryTransactionType::Adjustment, 4, now()->subDays(2));
    exportLedger($batch, InventoryTransactionType::Receipt, 5, now()->subDays(2), $other);
    exportLedger($batch, InventoryTransactionType::Receipt, 6, now()->subDays(60));
    exportLedger(exportBatch(exportItem('Tape'), 5), InventoryTransactionType::Receipt, 7, now()->subDay());

    $component = exportPageTest(TransactionHistory::class)
        ->set('search', 'gauze')
        ->set('type', 'receipt')
        ->set('direction', 'in')
        ->set('user', (string) $this->user->id)
        ->call('sort', 'created_at');

    expect(exportedColumn(runExport($component, $format), $format, 'Quantity'))->toBe(['1', '2']);

    $component->set('range', 'all')->set('type', '')->set('direction', 'out');

    expect(exportedColumn(runExport($component, $format), $format, 'Quantity'))->toBe(['-3']);
})->with('export formats');

test('the reconciliation export follows the search, category, location and status', function (string $format) {
    $office = InventoryCategories::factory()->create(['name' => 'Office', 'is_active' => true]);
    $coldRoom = StorageLocations::factory()->create(['name' => 'Cold Room']);

    // Stock with no ledger entry behind it overflows what the ledger expects.
    foreach (['Glove Overflow' => test()->location, 'Syringe Overflow' => test()->location, 'Glove Office' => test()->location, 'Glove Cold' => $coldRoom] as $name => $location) {
        $item = exportItem($name);
        $item->inventoryCategory()->sync([$name === 'Glove Office' ? $office->id : test()->category->id]);
        exportBatch($item, 5, ['storage_location_id' => $location->id]);
    }

    exportItem('Glove Balanced')->inventoryCategory()->sync([$this->category->id]);

    $component = exportPageTest(StockReconciliation::class)
        ->set('search', 'glove')
        ->set('category', $this->category->id)
        ->set('location', $this->location->id)
        ->set('status', 'overflow');

    expect(exportedColumn(runExport($component, $format), $format, 'Item'))->toBe(['Glove Overflow']);
})->with('export formats');

test('the audit log export follows the search, action, record type, user and dates', function (string $format) {
    $other = User::factory()->create();

    exportAudit('match older', now()->subDays(3));
    exportAudit('match newer', now()->subDays(2));
    exportAudit('match too old', now()->subDays(20));
    exportAudit('match too new', now());
    exportAudit('match wrong action', now()->subDays(2), ['action' => AuditAction::Deleted]);
    exportAudit('match wrong type', now()->subDays(2), ['subject_type' => 'ics']);
    exportAudit('match wrong user', now()->subDays(2), ['user_id' => $other->id]);
    exportAudit('unrelated', now()->subDays(2));

    $component = exportPageTest(AuditLogsPage::class)
        ->set('search', 'match')
        ->set('action', AuditAction::Updated->value)
        ->set('auditableType', AuditLogs::SUBJECT_REQUISITION)
        ->set('user', (string) $this->user->id)
        ->set('from', today()->subDays(5)->toDateString())
        ->set('to', today()->subDay()->toDateString());

    expect(exportedColumn(runExport($component, $format), $format, 'Reason'))->toBe(['match newer', 'match older']);
})->with('export formats');

test('the audit log export names system changes and lists each changed field', function () {
    exportAudit('Nightly fix', now(), ['user_id' => null]);

    $row = exportedSheet(runExport(exportPageTest(AuditLogsPage::class), 'xlsx'))['rows'][0];

    expect($row['User'])->toBe('System')
        ->and($row['Changes'])->toBe('Fund Cluster: 01 → 02');
});

/* ---------------------------------------------------------------------- */
/* Stock reconciliation */
/* ---------------------------------------------------------------------- */

test('the reconciliation pdf prints the chosen period by name', function (string $range, string $period) {
    exportItem('Gauze');

    runExport(exportPageTest(StockReconciliation::class)->set('range', $range), 'pdf')->assertFileDownloaded();

    expect($this->pdfData['filters'])->toContain("Period: {$period}");
})->with([
    'default' => ['30', 'Last 30 days (May 17, 2026 – Jun 15, 2026)'],
    'week' => ['7', 'Last 7 days (Jun 09, 2026 – Jun 15, 2026)'],
    'month to date' => ['mtd', 'Month to date (Jun 01, 2026 – Jun 15, 2026)'],
    'custom' => ['custom', 'Custom range (May 17, 2026 – Jun 15, 2026)'],
]);

test('the reconciliation workbook sums the items in a total row, only when there are items', function () {
    foreach (['Gauze', 'Tape'] as $name) {
        exportItem($name);
    }

    $component = exportPageTest(StockReconciliation::class);
    $total = exportedSheet(runExport($component, 'xlsx'))['total'];

    expect($total['Opening'])->toBe('=SUM(C6:C7)')
        ->and($total['Variance'])->toBe('=SUM(I6:I7)');

    $component->set('search', 'nothing-like-this');

    expect(exportedSheet(runExport($component, 'xlsx'))['total'])->toBeNull();
});

test('the reconciliation pdf totals the items and lists the exceptions', function () {
    foreach (['Gauze' => 5, 'Tape' => 7] as $name => $qty) {
        exportBatch(exportItem($name), $qty, ['batch_number' => "BAT-{$name}", 'received_at' => now()->subDays(2)]);
    }

    runExport(exportPageTest(StockReconciliation::class), 'pdf')->assertFileDownloaded();

    [$items, $exceptions] = $this->pdfData['sections'];
    $headers = array_column($items['columns'], 'header');
    $footer = array_combine($headers, $items['footer']);

    expect([$items['heading'], $exceptions['heading']])->toBe(['Items', 'Exceptions'])
        ->and($footer['Item'])->toBe('Total')
        ->and($footer['Actual'])->toBe(12)
        ->and($footer['Variance'])->toBe(12)
        ->and(array_column($exceptions['rows'], 2))->toContain('BAT-Gauze', 'BAT-Tape')
        ->and($this->pdfData['summary']['Items checked'])->toBe('2')
        ->and($this->pdfData['summary']['Net variance'])->toBe('+12 units');
});

test('an empty reconciliation pdf says so instead of printing a total row', function () {
    runExport(exportPageTest(StockReconciliation::class), 'pdf')->assertFileDownloaded();

    $html = view('pdf.monitoring-table', $this->pdfData)->render();

    expect($html)->toContain('No items to reconcile.')
        ->toContain('No ledger exceptions found.')
        ->not->toContain('Total');
});

test('the reconciliation workbook has the period in its title block and a sheet of exceptions', function () {
    // Stock that arrived without a Receipt entry is a ledger exception.
    exportBatch(exportItem('Gauze'), 5, ['batch_number' => 'BAT-NO-RECEIPT', 'received_at' => now()->subDays(2)]);

    $component = runExport(exportPageTest(StockReconciliation::class)->set('range', '7'), 'xlsx');

    $items = exportedSheet($component, 0);
    $exceptions = exportedSheet($component, 1);

    expect($items['title'][1])->toBe('Stock Reconciliation – Items')
        ->and($items['title'][2])->toContain('Period: Last 7 days (Jun 09, 2026 – Jun 15, 2026)')
        ->and($exceptions['title'][1])->toBe('Stock Reconciliation – Exceptions')
        ->and(array_column($exceptions['rows'], 'Batch'))->toContain('BAT-NO-RECEIPT');
});

test('the reconciliation row limit counts exceptions as well as items', function (string $format) {
    exportBatch(exportItem('Gauze'), 5, ['received_at' => now()->subDays(2)]);

    $component = exportPageTest(StockReconciliation::class);
    $items = $component->instance()->rows->count();
    $exceptions = $component->instance()->exceptions->count();

    expect($exceptions)->toBeGreaterThan(0);

    config(["exports.{$format}_max_rows" => $items + $exceptions - 1]);
    runExport($component, $format)->assertNoFileDownloaded();

    config(["exports.{$format}_max_rows" => $items + $exceptions]);
    runExport($component, $format)->assertFileDownloaded();
})->with('export formats');

/* ---------------------------------------------------------------------- */
/* Page size */
/* ---------------------------------------------------------------------- */

test('a page size sent by the browser is kept between 1 and 100', function (string $page) {
    $component = exportPageTest(seedExportPage($page, 0)['component']);

    $component->set('perPage', 0)->assertSet('perPage', 1)
        ->set('perPage', -5)->assertSet('perPage', 1)
        ->set('perPage', 100_000)->assertSet('perPage', 100);
})->with('export pages');

/* ---------------------------------------------------------------------- */
/* Number formats */
/* ---------------------------------------------------------------------- */

test('signed and decimal columns are real numbers with their own Excel formats', function () {
    $batch = exportBatch(exportItem('Gauze'), 500);
    exportLedger($batch, InventoryTransactionType::Receipt, 7, now()->subDay());

    $page = runExport(exportPageTest(TransactionHistory::class), 'xlsx');

    $path = (string) tempnam(sys_get_temp_dir(), 'export-test-');
    file_put_contents($path, base64_decode($page->effects['download']['content']));

    try {
        $sheet = IOFactory::load($path, readers: [IOFactory::READER_XLSX])->getSheet(0);
    } finally {
        @unlink($path);
    }

    $column = array_search('Quantity', $sheet->rangeToArray('A5:Z5')[0], true);
    $cell = $sheet->getCell([$column + 1, 6]);

    expect($cell->getValue())->toBe(7)
        ->and($cell->getStyle()->getNumberFormat()->getFormatCode())->toBe(TableWorkbook::SIGNED_INTEGER)
        ->and($cell->getFormattedValue())->toBe('+7')
        ->and(ExportColumnType::SignedInteger->display(-1234))->toBe('-1,234')
        ->and(ExportColumnType::SignedInteger->display(0))->toBe('0')
        ->and(ExportColumnType::Decimal->excelFormat())->toBe(TableWorkbook::DECIMAL)
        ->and(ExportColumnType::Decimal->isNumeric())->toBeTrue()
        ->and(ExportColumnType::Decimal->display(0.5))->toBe('0.50');
});

test('each export follows the column the table is sorted by', function (string $page, string $column, int $clicks, string $format) {
    $fixture = seedExportPage($page, 3);
    $component = exportPageTest($fixture['component']);

    foreach (range(1, $clicks) as $click) {
        $component->call('sort', $column);
    }

    expect(exportedColumn(runExport($component, $format), $format, $fixture['column']))->toBe(array_reverse($fixture['expected']));
})->with([
    'stock monitoring' => ['stock monitoring', 'name', 2],
    'expiration monitoring' => ['expiration monitoring', 'batch_number', 2],
    'transaction history' => ['transaction history', 'created_at', 1],
    'stock reconciliation' => ['stock reconciliation', 'item', 2],
    'audit logs' => ['audit logs', 'created_at', 1],
])->with('export formats');

test('the property register export follows the column the table is sorted by', function (string $format) {
    foreach ([PropertyDocumentStatus::Returned, PropertyDocumentStatus::Active, PropertyDocumentStatus::Disposed] as $status) {
        $document = PropertyDocuments::factory()->create(['status' => $status, 'finalized_at' => now()]);
        PropertyDocumentLines::factory()->create(['property_document_id' => $document->id, 'item_name' => "{$status->label()} thing"]);
    }

    $component = exportPageTest(PropertyRegister::class)->set('status', '')->call('sort', 'status');
    $onScreen = collect($component->instance()->lines->items())->pluck('item_name')->all();

    expect($onScreen)->toBe(['Active thing', 'Returned thing', 'Disposed thing'])
        ->and(array_map(fn (string $item): string => implode(' ', array_slice(explode(' ', $item), 0, 2)), exportedColumn(runExport($component, $format), $format, 'Item')))->toBe($onScreen);
})->with('export formats');

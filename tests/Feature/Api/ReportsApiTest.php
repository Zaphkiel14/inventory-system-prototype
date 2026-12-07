<?php

use App\Enums\InventoryTransactionType;
use App\Enums\ReportSection;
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
use App\Services\Reports\ReportAnalytics;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

    Http::preventStrayRequests();
    Notification::fake();
});

/**
 * Stock that puts at least one row in every report section.
 */
function seedReportData(): void
{
    $user = User::factory()->create();
    InventoryCategories::factory()->create();

    $supplier = Suppliers::factory()->create(['name' => 'Acme Supply']);
    $location = StorageLocations::factory()->create(['name' => 'Main Storage Room']);

    $paper = InventoryItems::factory()->create(['name' => 'A4 Copy Paper', 'minimum_stock' => 5, 'reorder_level' => 100, 'is_active' => true]);
    $ink = InventoryItems::factory()->create(['name' => 'Printer Ink', 'minimum_stock' => 5, 'reorder_level' => 20, 'is_active' => true]);
    InventoryItems::factory()->create(['name' => 'Stapler', 'minimum_stock' => 5, 'reorder_level' => 20, 'is_active' => true]);

    $receive = function (InventoryItems $item, int $qty, float $cost, CarbonInterface $at, ?CarbonInterface $expires = null) use ($user, $supplier, $location): InventoryBatches {
        $receipt = StockReceipts::factory()->create(['supplier_id' => $supplier->id, 'received_by' => $user->id, 'received_date' => $at]);

        $batch = InventoryBatches::factory()->create([
            'inventory_item_id' => $item->id,
            'stock_receipt_id' => $receipt->id,
            'storage_location_id' => $location->id,
            'received_qty' => $qty,
            'remaining_qty' => $qty,
            'unit_cost' => $cost,
            'expiration_date' => $expires,
        ]);

        recordMovement($batch, $user, InventoryTransactionType::Receipt, $qty, $at);

        return $batch;
    };

    $paperBatch = $receive($paper, 40, 10.5, now()->subDays(5), today()->addDays(10));
    $inkBatch = $receive($ink, 60, 3, now()->subDays(20), today()->addDays(25));
    $receive($paper, 20, 10, now()->subDays(50));

    recordMovement($paperBatch, $user, InventoryTransactionType::Issuance, -4, now()->subDays(2));
    recordMovement($inkBatch, $user, InventoryTransactionType::Issuance, -9, now()->subDays(8));

    InventoryAdjustments::factory()->damage()->create(['batch_id' => $paperBatch->id, 'user_id' => $user->id]);
    Requisitions::factory()->pending()->create(['submitted_at' => now()->subDays(3)]);
}

function recordMovement(InventoryBatches $batch, User $user, InventoryTransactionType $type, int $qty, CarbonInterface $at): void
{
    $row = new InventoryTransactions([
        'inventory_item_id' => $batch->inventory_item_id,
        'batch_id' => $batch->id,
        'user_id' => $user->id,
        'type' => $type,
        'quantity' => $qty,
        'balance_after' => 0,
        'reference_type' => 'test',
        'reference_id' => 1,
    ]);
    $row->created_at = $at;
    $row->save();
}

function reportsUrl(?string $section = null, array $query = []): string
{
    return $section === null
        ? route('api.v1.reports.index', $query)
        : route('api.v1.reports.show', ['section' => $section, ...$query]);
}

/**
 * What the response should contain for a section: the shared analytics result as
 * JSON, with the two things the public API changes: summary money is rounded to
 * centavos, and reorder rows lose their id and carry a UTC offset on dates.
 */
function analyticsJson(ReportSection $section, ReportPeriod $period, ?int $limit = null, int $expiringDays = 30): mixed
{
    $data = (new ReportAnalytics)->section($section, $period, $section->supportsLimit() ? $limit : null, $expiringDays);

    if ($section === ReportSection::Summary) {
        $data['stock_value'] = round($data['stock_value'], 2);
        $data['expired_value'] = round($data['expired_value'], 2);
    }

    if ($section === ReportSection::ReorderItems) {
        $data = $data->map(fn (InventoryItems $item): array => [
            ...Arr::except($item->toArray(), 'id'),
            'last_received_at' => $item->last_received_at === null ? null : CarbonImmutable::parse($item->last_received_at)->toIso8601String(),
        ]);
    }

    return json_decode(json_encode($data), true);
}

test('guests get every section with the period meta and a public cache header', function () {
    seedReportData();

    $response = $this->get(reportsUrl());

    $response->assertOk()
        ->assertJsonPath('meta.api_version', 'v1')
        ->assertJsonPath('meta.period.range', '90')
        ->assertJsonPath('meta.period.from', '2026-09-08')
        ->assertJsonPath('meta.period.to', '2026-12-06')
        ->assertJsonPath('meta.period.previous_from', '2026-06-10')
        ->assertJsonPath('meta.period.previous_to', '2026-09-07')
        ->assertJsonPath('meta.period.group_by', 'week')
        ->assertJsonPath('meta.expiring_days', 30)
        ->assertJsonStructure(['data', 'meta' => ['limit', 'generated_at']]);

    expect(array_keys($response->json('data')))->toBe(array_column(ReportSection::cases(), 'value'))
        ->and($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=60');
});

test('each section can be fetched on its own with its description', function (ReportSection $section) {
    seedReportData();

    $response = $this->get(reportsUrl($section->value));

    $response->assertOk()
        ->assertJsonPath('meta.api_version', 'v1')
        ->assertJsonPath('meta.period.range', '90')
        ->assertJsonPath('meta.section', [
            'key' => $section->value,
            'label' => $section->label(),
            'description' => $section->description(),
            'snapshot' => $section->isSnapshot(),
        ]);

    expect($response->json('data'))->not->toBeEmpty()
        ->and($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=60');
})->with(ReportSection::cases());

test('every section matches the figures the reports page uses', function (ReportSection $section) {
    seedReportData();

    $query = ['range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-12-06', 'group_by' => 'week', 'limit' => 1, 'expiring_days' => 15];
    $period = ReportPeriod::fromInput('custom', '2026-11-01', '2026-12-06', 'week');

    $expected = analyticsJson($section, $period, 1, 15);

    $data = $this->get(reportsUrl($section->value, $query))->assertOk()->json('data');

    expect($expected)->not->toBeEmpty()
        ->and($data)->toEqual($expected)
        ->and($this->get(reportsUrl(null, [...$query, 'sections' => [$section->value]]))->json("data.{$section->value}"))->toEqual($expected);
})->with(ReportSection::cases());

test('sections[] narrows the index and keeps the enum order', function () {
    seedReportData();

    $response = $this->get(reportsUrl(null, ['sections' => ['expiring', 'summary']]));

    $response->assertOk();

    expect(array_keys($response->json('data')))->toBe(['summary', 'expiring']);
});

test('a custom range and grouping are applied and reported in the meta', function () {
    seedReportData();

    $response = $this->get(reportsUrl('movement', ['range' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-06', 'group_by' => 'month']));

    $response->assertOk()
        ->assertJsonPath('meta.period.range', 'custom')
        ->assertJsonPath('meta.period.from', '2026-12-01')
        ->assertJsonPath('meta.period.to', '2026-12-06')
        ->assertJsonPath('meta.period.previous_from', '2026-11-25')
        ->assertJsonPath('meta.period.previous_to', '2026-11-30')
        ->assertJsonPath('meta.period.group_by', 'month')
        ->assertJsonPath('data', [['date' => '2026-12-01', 'received' => 40, 'issued' => 4, 'written_down' => 0]]);
});

test('limit caps a ranked section and is echoed in the meta', function () {
    seedReportData();

    $response = $this->get(reportsUrl('top-issued', ['limit' => 1]));

    $response->assertOk()
        ->assertJsonPath('meta.limit', 1)
        ->assertJsonPath('data', [['item' => 'Printer Ink', 'units' => 9]]);
});

test('ranked sections stop at 100 rows when no limit is given', function () {
    InventoryCategories::factory()->create();
    InventoryItems::factory()->count(101)->create(['reorder_level' => 20, 'is_active' => true]);

    $response = $this->get(reportsUrl('reorder-items'));

    $response->assertOk()
        ->assertJsonPath('meta.limit', 100)
        ->assertJsonCount(100, 'data');
});

test('reorder items expose only their stock fields, with offset-carrying dates', function () {
    seedReportData();

    $rows = collect($this->get(reportsUrl('reorder-items'))->assertOk()->json('data'))->keyBy('name');

    expect(array_keys($rows['A4 Copy Paper']))->toBe(['name', 'item_code', 'unit', 'minimum_stock', 'reorder_level', 'available_qty', 'last_received_at', 'health', 'shortfall'])
        ->and($rows['A4 Copy Paper']['last_received_at'])->toBe('2026-12-01T10:00:00+08:00')
        ->and($rows['Stapler']['last_received_at'])->toBeNull();
});

test('invalid filters are rejected with a 422', function (array $query, string $field) {
    $this->get(reportsUrl(null, $query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown range' => [['range' => '45'], 'range'],
    'custom without dates' => [['range' => 'custom'], 'from'],
    'date in another format' => [['range' => 'custom', 'from' => '03/01/2026', 'to' => '2026-03-31'], 'from'],
    'NUL byte inside a date' => [['range' => 'custom', 'from' => '2026-03'.chr(0).'-01', 'to' => '2026-03-31'], 'from'],
    'from after to' => [['range' => 'custom', 'from' => '2026-03-31', 'to' => '2026-03-01'], 'from'],
    'to in the future' => [['range' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-07'], 'to'],
    'span over 1096 days' => [['range' => 'custom', 'from' => '2022-01-01', 'to' => '2026-01-01'], 'to'],
    'unknown group by' => [['group_by' => 'decade'], 'group_by'],
    'unknown section' => [['sections' => ['not-a-section']], 'sections.0'],
    'limit zero' => [['limit' => 0], 'limit'],
    'limit over 100' => [['limit' => 101], 'limit'],
    'expiring days zero' => [['expiring_days' => 0], 'expiring_days'],
    'expiring days over a year' => [['expiring_days' => 366], 'expiring_days'],
]);

test('a single section validates its filters too', function () {
    $this->get(reportsUrl('top-issued', ['limit' => 101]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('limit');
});

test('an unknown section is a JSON 404 that names no internal class', function () {
    $this->get(reportsUrl('not-a-section'))
        ->assertNotFound()
        ->assertJsonStructure(['message'])
        ->assertDontSee('ReportSection');
});

test('write methods are not allowed', function (string $method, ?string $section) {
    $this->call($method, reportsUrl($section))->assertMethodNotAllowed();
})->with(['POST', 'PUT', 'PATCH', 'DELETE'])->with([
    'index' => [null],
    'a section' => ['summary'],
]);

test('reading the reports writes nothing and notifies nobody', function () {
    seedReportData();
    User::factory()->create(['notify_stock_alerts' => true]);
    // Expires without any stock movement, so the stored stock status is now stale.
    $this->travelTo(now()->addDays(40));

    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });

    $this->get(reportsUrl())->assertOk();

    expect($writes)->toBe([]);
    Notification::assertNothingSent();
});

test('the API is throttled to 60 requests a minute per IP', function () {
    $url = reportsUrl('stock-health');

    foreach (range(1, 60) as $hit) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertTooManyRequests()->assertHeader('Retry-After');
    $this->get(reportsUrl())->assertTooManyRequests();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->get($url)->assertOk();

    $this->travel(61)->seconds();

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get($url)->assertOk();
});

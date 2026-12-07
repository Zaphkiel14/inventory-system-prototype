<?php

use App\Enums\ReportSection;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));

    Http::preventStrayRequests();
    Notification::fake();
});

/**
 * Every key used anywhere in a decoded JSON payload.
 *
 * @return list<string>
 */
function reportsApiKeys(mixed $payload): array
{
    if (! is_array($payload)) {
        return [];
    }

    $keys = [];

    foreach ($payload as $key => $value) {
        if (is_string($key)) {
            $keys[] = $key;
        }

        $keys = [...$keys, ...reportsApiKeys($value)];
    }

    return array_values(array_unique($keys));
}

test('no section exposes staff, requester or internal id data', function () {
    $staff = User::factory()->create(['name' => 'Staff Secretperson', 'email' => 'staff.secret@example.test']);
    InventoryCategories::factory()->create();
    $supplier = Suppliers::factory()->create();
    $location = StorageLocations::factory()->create();
    $item = InventoryItems::factory()->create(['minimum_stock' => 5, 'reorder_level' => 100, 'is_active' => true]);
    $receipt = StockReceipts::factory()->create(['supplier_id' => $supplier->id, 'received_by' => $staff->id, 'received_date' => now()]);
    $batch = InventoryBatches::factory()->create([
        'inventory_item_id' => $item->id,
        'stock_receipt_id' => $receipt->id,
        'storage_location_id' => $location->id,
        'remaining_qty' => 10,
        'expiration_date' => today()->addDays(5),
    ]);
    InventoryAdjustments::factory()->damage()->create(['batch_id' => $batch->id, 'user_id' => $staff->id]);
    Requisitions::factory()->create(['user_id' => $staff->id, 'purpose' => 'Confidential ward purpose', 'submitted_at' => now()]);

    $response = $this->get(route('api.v1.reports.index'))->assertOk();

    expect(array_keys($response->json('data')))->toHaveCount(count(ReportSection::cases()));

    $leakyKeys = array_filter(
        reportsApiKeys($response->json()),
        fn (string $key): bool => preg_match('/(^id$|_id$|(?<!group)_by$|email|user|requester|purpose|password|token|remarks)/i', $key) === 1,
    );

    expect(array_values($leakyKeys))->toBe([])
        ->and($response->getContent())
        ->not->toContain('Secretperson')
        ->not->toContain('staff.secret@example.test')
        ->not->toContain('Confidential ward purpose')
        ->and($response->headers->getCookies())->toBe([]);
});

test('a forged X-Forwarded-For header does not reset the throttle', function () {
    $url = route('api.v1.reports.show', ['section' => 'stock-health']);

    foreach (range(1, 60) as $hit) {
        $this->get($url, ['X-Forwarded-For' => "203.0.113.{$hit}"])->assertOk();
    }

    $this->get($url, [
        'X-Forwarded-For' => '198.51.100.1',
        'X-Real-IP' => '198.51.100.2',
        'Forwarded' => 'for=198.51.100.3',
    ])->assertTooManyRequests();
});

test('type-juggled filters are rejected rather than crashing', function (string $query) {
    $this->get(route('api.v1.reports.index').'?'.$query)->assertUnprocessable();
})->with([
    'array to' => 'range=custom&from=2026-01-01&to[]=2026-02-01',
    'array from' => 'range=custom&from[]=2026-01-01&to=2026-02-01',
    'array range' => 'range[]=custom',
    'array limit' => 'limit[]=1',
    'array group by' => 'group_by[]=day',
    'array expiring days' => 'expiring_days[]=1',
    'nested sections' => 'sections[0][a]=summary',
    'scalar sections' => 'sections=summary',
    'exponent limit' => 'limit=1e9',
    'SQL in limit' => 'limit=1%3BDROP+TABLE+users',
]);

test('a NUL byte in a date filter is a validation error, not a server error', function (string $query) {
    $this->get(route('api.v1.reports.index').'?'.$query)->assertUnprocessable();
})->with([
    'in from' => 'range=custom&from=2026-01-01%00x&to=2026-02-01',
    'in to' => 'range=custom&from=2026-01-01&to=2026-02-01%00x',
    'in to on a preset range' => 'to=2026%00x',
]);

test('errors do not show a stack trace or file paths when debug is off', function () {
    config(['app.debug' => false]);

    foreach ([
        $this->get(route('api.v1.reports.show', ['section' => 'nope']))->assertNotFound(),
        $this->post(route('api.v1.reports.index'))->assertMethodNotAllowed(),
    ] as $response) {
        expect(array_keys($response->json()))->toBe(['message']);
    }
});

test('an unknown section does not name the internal enum class', function () {
    config(['app.debug' => false]);

    $response = $this->get(route('api.v1.reports.show', ['section' => 'nope']))->assertNotFound();

    expect($response->json('message'))->not->toContain('App\\');
});

test('the staff user endpoint stays closed to anonymous callers', function (array $headers) {
    $this->get('/api/user', $headers)->assertUnauthorized();
})->with([
    'no credentials' => [[]],
    'browser accept header' => [['Accept' => 'text/html']],
    'forged bearer token' => [['Authorization' => 'Bearer 1|forged']],
]);

test('the staff export routes, which share the filters, reject a NUL byte too', function (string $format) {
    $this->actingAs(User::factory()->create())
        ->get(route('monitoring.reports.export', ['format' => $format]).'?to=2026%00x')
        ->assertRedirect()
        ->assertSessionHasErrors('to');
})->with(['pdf', 'xlsx']);

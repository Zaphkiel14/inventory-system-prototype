<?php

use App\Enums\AuditAction;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Models\AuditLogs;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\User;
use App\Support\Money;
use App\Support\PropertySettings;
use Database\Seeders\IctEquipmentSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/IntegrationHelpers.php';

beforeEach(function () {
    $this->travelTo('2026-12-23 10:00:00');
    Cache::flush();
    config(['services.administrative_areas.url' => 'https://areas.test/api/administrative-areas']);
    Http::preventStrayRequests();
    $this->ict = ictCategory();
});

function fakeIctOffices(): void
{
    $areas = collect(range(1, 40))->map(fn (int $id): array => [
        'id' => $id,
        'name' => "Office {$id}",
        'abbreviation' => "O{$id}",
        'type' => $id <= 5 ? 'office' : 'unit',
        'parent_id' => $id <= 5 ? null : ($id % 5) + 1,
    ]);

    Http::fake(['areas.test/*' => Http::response(['status' => 200, 'data' => $areas->all()])]);
}

function seedIctEquipment(): void
{
    app()->call([new IctEquipmentSeeder, 'run']);
}

/** @return array<string, int> */
function ictRecordCounts(): array
{
    return [
        'items' => InventoryItems::query()->count(),
        'documents' => PropertyDocuments::query()->count(),
        'lines' => PropertyDocumentLines::query()->count(),
        'batches' => InventoryBatches::query()->count(),
        'transactions' => InventoryTransactions::query()->count(),
    ];
}

/**
 * Every row of a paginated integration endpoint, following next_page_url.
 *
 * @return list<array<string, mixed>>
 */
function allApiRows(object $test, string $url): array
{
    $rows = [];

    while ($url !== null) {
        $response = $test->getJson($url)->assertOk();
        $rows = [...$rows, ...$response->json('data')];
        $url = $response->json('next_page_url');
    }

    return $rows;
}

it('adds finalized ICT units without touching existing records or stock, and PMSS can read them all', function () {
    fakeIctOffices();
    User::factory()->create(['notify_stock_alerts' => true]);
    $oldItem = itemIn($this->ict, ['name' => 'Existing Laptop']);
    $oldDocument = PropertyDocuments::factory()->finalized()->create();
    $oldLine = PropertyDocumentLines::factory()->create([
        'property_document_id' => $oldDocument->id,
        'inventory_item_id' => $oldItem->id,
    ]);
    $snapshot = fn (): array => [
        $oldItem->fresh()->getAttributes(),
        $oldDocument->fresh()->getAttributes(),
        $oldLine->fresh()->getAttributes(),
    ];
    $oldRecords = $snapshot();
    $before = ictRecordCounts();
    Mail::fake();
    Notification::fake();

    $this->travel(1)->minutes();
    seedIctEquipment();

    expect($snapshot())->toBe($oldRecords)
        ->and(InventoryBatches::query()->count())->toBe($before['batches'])
        ->and(InventoryTransactions::query()->count())->toBe($before['transactions']);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();

    $items = InventoryItems::query()->whereKeyNot($oldItem->id)->with('inventoryCategory')->get()->keyBy('id');
    $documents = PropertyDocuments::query()->whereKeyNot($oldDocument->id)->with('lines')->get();
    $lines = PropertyDocumentLines::query()->whereKeyNot($oldLine->id)->get();

    expect(IctEquipmentSeeder::UNIT_COUNT)->toBe(300)
        ->and($lines)->toHaveCount(IctEquipmentSeeder::UNIT_COUNT)
        ->and($lines->every(fn ($line) => $line->quantity === 1
            && $line->issued_property_unit_id === null
            && $items->has($line->inventory_item_id)))->toBeTrue()
        ->and($items->pluck('item_code'))->toContain('ICT-0001')
        ->and($items->reject(fn ($item) => preg_match('/^ICT-\d{4}$/', $item->item_code) === 1
            && $item->inventoryCategory->pluck('id')->contains($this->ict->id))->pluck('item_code')->all())->toBe([]);

    // Data quality, collected per document so a failure names the offenders.
    $problems = [];

    foreach ($documents as $document) {
        $isPar = $document->type === PropertyDocumentType::Par;
        $pattern = $isPar ? PropertySettings::parPattern() : PropertySettings::icsPattern();
        $checks = [
            'hand-encoded' => $document->requisition_id === null && $document->stock_issuance_id === null,
            'number' => PropertySettings::matchesPattern($pattern, (string) $document->document_number)
                && ($isPar || str_starts_with($document->document_number, strtoupper($document->ics_class->value).'-')),
            'header' => collect(['fund_cluster', 'from_name', 'from_position', 'from_date', 'to_name', 'to_position', 'to_date'])
                ->every(fn (string $field) => filled($document->{$field})),
            'location' => filled($document->location) && $document->location_area_id >= 1 && $document->location_area_id <= 40,
            'document date' => $document->document_date->lte(today()),
            'finalized' => $document->finalized_at !== null && $document->status !== PropertyDocumentStatus::Draft,
            'has lines' => $document->lines->isNotEmpty(),
        ];

        foreach ($document->lines as $line) {
            $cost = Money::centavos((string) $line->unit_cost);
            $ppe = Money::centavos(PropertySettings::ppeThreshold());
            $splv = Money::centavos(PropertySettings::splvThreshold());

            $checks["line {$line->id} cost"] = match (true) {
                $isPar => $cost >= $ppe,
                $document->ics_class->value === 'sphv' => $cost > $splv && $cost < $ppe,
                default => $cost > 0 && $cost <= $splv,
            };
            $checks["line {$line->id} acquired"] = $line->date_acquired !== null && $line->date_acquired->lte($document->document_date);
            $checks["line {$line->id} prefix"] = $isPar
                || str_starts_with((string) $line->property_number, $document->ics_class->value === 'splv' ? 'LV-' : 'HV-');
        }

        foreach (array_keys(array_filter($checks, fn (bool $passed) => ! $passed)) as $failed) {
            $problems[] = "{$document->label()}: {$failed}";
        }
    }

    expect($problems)->toBe([])
        ->and($lines->pluck('serial_number')->filter()->unique())->toHaveCount($lines->count())
        ->and($lines->pluck('property_number')->filter()->unique())->toHaveCount($lines->count())
        ->and($documents->pluck('location_area_id')->unique()->count())->toBeGreaterThanOrEqual(25);

    $types = [
        'desktop' => '/desktop/i', 'laptop' => '/laptop|notebook/i', 'printer' => '/printer/i',
        'server' => '/\bserver\b/i', 'switch' => '/\bswitch\b/i', 'router' => '/router/i',
        'UPS' => '/\bUPS\b|uninterruptible/i', 'scanner' => '/scanner/i', 'projector' => '/projector/i',
    ];
    $missing = array_keys(array_filter($types, fn (string $type) => $lines->pluck('item_name')->every(fn (string $name) => preg_match($type, $name) !== 1)));

    expect($missing)->toBe([]);

    $unitsByStatus = $documents->groupBy(fn ($document) => $document->status->value)
        ->map(fn ($group) => $group->sum(fn ($document) => $document->lines->count()));

    expect($unitsByStatus->get('active', 0))->toBeGreaterThanOrEqual((int) ceil(IctEquipmentSeeder::UNIT_COUNT * 0.85))
        ->and($unitsByStatus->get('returned', 0))->toBeGreaterThanOrEqual(3)
        ->and($unitsByStatus->get('transferred', 0))->toBeGreaterThanOrEqual(3)
        ->and($unitsByStatus->get('disposed', 0))->toBeGreaterThanOrEqual(3);

    $audited = fn (AuditAction $action) => AuditLogs::query()
        ->where('action', $action)
        ->where('auditable_type', (new PropertyDocuments)->getMorphClass())
        ->pluck('auditable_id')
        ->map(fn (string $id) => (int) $id);

    expect($documents->pluck('id')->diff($audited(AuditAction::Finalized))->all())->toBe([])
        ->and($documents->reject(fn ($document) => $document->status === PropertyDocumentStatus::Active)
            ->pluck('id')->diff($audited(AuditAction::StatusChanged))->all())->toBe([]);

    Sanctum::actingAs(User::factory()->create(), ['ict-properties:read']);
    $apiItemIds = array_column(allApiRows($this, '/api/v1/ict-items'), 'id');
    $apiLineIds = array_column(allApiRows($this, '/api/v1/ict-properties'), 'id');

    expect($items->keys()->diff($apiItemIds)->all())->toBe([])
        ->and($apiLineIds)->toEqualCanonicalizing([$oldLine->id, ...$lines->pluck('id')->all()]);
});

it('numbers around existing documents and adds nothing on a second run', function () {
    fakeIctOffices();
    User::factory()->create();
    // Take the first number of every series in each of the last 72 months, so
    // whichever months the seeder dates its documents in are already in use.
    foreach (range(0, 71) as $monthsAgo) {
        $period = today()->startOfMonth()->subMonths($monthsAgo)->format('Y-m');

        PropertyDocuments::factory()->ics()->finalized()->create(['document_number' => "SPLV-{$period}-001"]);
        PropertyDocuments::factory()->ics(PropertyClass::Sphv)->finalized()->create(['document_number' => "SPHV-{$period}-001"]);
        PropertyDocuments::factory()->par()->finalized()->create(['document_number' => "{$period}-001"]);
    }
    $blockers = PropertyDocuments::query()->pluck('document_number', 'id');

    seedIctEquipment();

    $added = PropertyDocuments::query()->whereKeyNot($blockers->keys())->pluck('document_number');
    $series = fn (string $number) => substr($number, 0, -3);

    expect(PropertyDocumentLines::query()->count())->toBe(IctEquipmentSeeder::UNIT_COUNT)
        ->and($added->map($series)->intersect($blockers->map($series)))->not->toBeEmpty()
        ->and($added->intersect($blockers)->all())->toBe([]);

    $after = ictRecordCounts();
    seedIctEquipment();

    expect(ictRecordCounts())->toBe($after);
});

it('adds nothing when the office list is unavailable', function () {
    Http::fake(['areas.test/*' => Http::response([], 500)]);
    $before = ictRecordCounts();

    seedIctEquipment();

    expect(ictRecordCounts())->toBe($before);
});

it('refuses to run in production', function () {
    fakeIctOffices();
    $before = ictRecordCounts();
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => seedIctEquipment())->toThrow(Exception::class)
        ->and(ictRecordCounts())->toBe($before);
});

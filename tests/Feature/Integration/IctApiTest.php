<?php

use App\Enums\PropertyDocumentStatus;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\Settings;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use Database\Seeders\PropertyItemsSeeder;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/IntegrationHelpers.php';

beforeEach(function () {
    $this->travelTo('2026-12-18 10:00:00');
    $this->ict = ictCategory();
    $this->item = itemIn($this->ict, ['name' => 'Laptop']);
});

function asPmss(array $abilities = ['ict-properties:read']): User
{
    $user = User::factory()->create();
    Sanctum::actingAs($user, $abilities);

    return $user;
}

function lineOn(PropertyDocuments $document, $item, array $attributes = []): PropertyDocumentLines
{
    return PropertyDocumentLines::factory()->create([
        'property_document_id' => $document->id,
        'inventory_item_id' => $item?->id,
        ...$attributes,
    ]);
}

describe('token auth', function () {
    it('refuses requests without a token', function () {
        $this->getJson('/api/v1/ict-items')->assertUnauthorized();
        $this->getJson('/api/v1/ict-properties')->assertUnauthorized();
    });

    it('refuses a token without the needed ability', function () {
        asPmss(['registration-requests:create']);

        $this->getJson('/api/v1/ict-items')->assertForbidden();
        $this->getJson('/api/v1/ict-properties')->assertForbidden();
    });

    it('refuses a token whose user is inactive', function () {
        $user = User::factory()->inactive()->create();
        Sanctum::actingAs($user, ['ict-properties:read']);

        $this->getJson('/api/v1/ict-items')->assertForbidden();
    });

    it('refuses a real bearer token once its user is deactivated', function () {
        $user = User::factory()->create();
        $token = $user->createToken('pmss', ['ict-properties:read'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/ict-items')->assertOk();

        $user->forceFill(['is_active' => false])->save();
        app('auth')->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/ict-items')->assertForbidden();
    });
});

describe('ict items', function () {
    it('lists only items in the ICT category', function () {
        $other = itemIn(InventoryCategories::factory()->create(['is_active' => true]), ['name' => 'Paper']);
        asPmss();

        $response = $this->getJson('/api/v1/ict-items')->assertOk();

        expect(collect($response->json('data'))->pluck('id')->all())->toBe([$this->item->id])
            ->and($response->json('data.0'))->toBe(['id' => $this->item->id, 'item_code' => $this->item->item_code, 'name' => 'Laptop'])
            ->and(collect($response->json('data'))->pluck('id'))->not->toContain($other->id);
    });

    it('follows the saved category id even when the category is renamed', function () {
        $this->ict->update(['name' => 'Computers and Gadgets']);
        asPmss();

        $this->getJson('/api/v1/ict-items')->assertOk()->assertJsonPath('data.0.id', $this->item->id);
    });

    it('returns nothing when the ICT category is not set up', function () {
        Settings::query()->where('key', 'integrations.ict_category_id')->delete();
        cache()->flush();
        asPmss();

        $this->getJson('/api/v1/ict-items')->assertOk()->assertJsonPath('data', []);
    });
});

describe('ict properties', function () {
    it('lists finalized lines of every post-draft status and never drafts', function () {
        $statuses = [PropertyDocumentStatus::Active, PropertyDocumentStatus::Returned, PropertyDocumentStatus::Transferred, PropertyDocumentStatus::Renewed, PropertyDocumentStatus::Disposed];
        $expected = [];

        foreach ($statuses as $status) {
            $document = PropertyDocuments::factory()->finalized()->create(['status' => $status]);
            $expected[] = lineOn($document, $this->item)->id;
        }

        lineOn(PropertyDocuments::factory()->create(), $this->item);
        asPmss();

        $response = $this->getJson('/api/v1/ict-properties')->assertOk();

        expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())->toBe(collect($expected)->sort()->values()->all())
            ->and(collect($response->json('data'))->pluck('document_status')->unique()->sort()->values()->all())
            ->toBe(collect($statuses)->map->value->sort()->values()->all());
    });

    it('excludes lines of non-ICT items and lines without an item', function () {
        $document = PropertyDocuments::factory()->finalized()->create();
        lineOn($document, itemIn(InventoryCategories::factory()->create(['is_active' => true])));
        lineOn($document, null);
        $ict = lineOn($document, $this->item);
        asPmss();

        $this->getJson('/api/v1/ict-properties')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ict->id);
    });

    it('returns the agreed fields', function () {
        $document = PropertyDocuments::factory()->finalized()->create([
            'document_number' => 'SPLV-2026-12-001',
            'to_name' => 'Jane Requester',
            'to_position' => 'Nurse II',
            'location' => 'EU',
            'location_detail' => 'Room 3',
        ]);
        $line = lineOn($document, $this->item, [
            'item_name' => 'Laptop 14"', 'brand' => 'Dell', 'model' => 'X-1', 'serial_number' => 'SN-1',
            'property_number' => 'LV-0001', 'date_acquired' => '2026-11-01',
        ]);
        asPmss();

        $row = $this->getJson('/api/v1/ict-properties')->assertOk()->json('data.0');

        expect(array_keys($row))->toBe([
            'id', 'inventory_item_id', 'item_name', 'property_number', 'serial_number', 'brand', 'model', 'date_acquired',
            'document_id', 'document_number', 'document_type', 'document_status', 'to_name', 'to_position', 'location',
            'location_detail', 'updated_at',
        ])->and($row)->toMatchArray([
            'id' => $line->id, 'inventory_item_id' => $this->item->id, 'item_name' => 'Laptop 14"',
            'property_number' => 'LV-0001', 'serial_number' => 'SN-1', 'brand' => 'Dell', 'model' => 'X-1',
            'date_acquired' => '2026-11-01', 'document_id' => $document->id, 'document_number' => 'SPLV-2026-12-001',
            'document_type' => 'ics', 'document_status' => 'active', 'to_name' => 'Jane Requester',
            'to_position' => 'Nurse II', 'location' => 'EU', 'location_detail' => 'Room 3',
        ]);
    });

    it('picks up a document status change with updated_since even if the line did not change', function () {
        $document = PropertyDocuments::factory()->finalized()->create();
        $changed = lineOn($document, $this->item);
        $untouched = lineOn(PropertyDocuments::factory()->finalized()->create(), $this->item);
        asPmss();

        $this->travelTo('2026-12-18 12:00:00');
        $since = now()->toIso8601String();
        $this->travel(5)->minutes();
        $document->forceFill(['status' => PropertyDocumentStatus::Returned])->save();

        $ids = collect($this->getJson('/api/v1/ict-properties?updated_since='.urlencode($since))->assertOk()->json('data'))->pluck('id');

        expect($ids->all())->toBe([$changed->id])->and($ids)->not->toContain($untouched->id);
    });

    it('rejects an invalid updated_since with 422', function () {
        asPmss();

        $this->getJson('/api/v1/ict-properties?updated_since=not-a-date')->assertUnprocessable()->assertJsonValidationErrors('updated_since');
    });

    it('paginates', function () {
        $document = PropertyDocuments::factory()->finalized()->create();
        collect(range(1, 5))->each(fn () => lineOn($document, $this->item));
        asPmss();

        $first = $this->getJson('/api/v1/ict-properties?per_page=2')->assertOk();
        $third = $this->getJson('/api/v1/ict-properties?per_page=2&page=3')->assertOk();

        expect($first->json('total'))->toBe(5)->and($first->json('data'))->toHaveCount(2)
            ->and($third->json('data'))->toHaveCount(1);
        $this->getJson('/api/v1/ict-properties?per_page=500')->assertUnprocessable();
    });

    it('keeps per_page and updated_since when a client follows next_page_url', function () {
        $this->travelTo('2026-12-18 08:00:00');
        $older = lineOn(PropertyDocuments::factory()->finalized()->create(), $this->item);
        $this->travelTo('2026-12-18 10:00:00');
        $document = PropertyDocuments::factory()->finalized()->create();
        $matching = collect(range(1, 5))->map(fn () => lineOn($document, $this->item)->id);
        asPmss();

        $url = '/api/v1/ict-properties?per_page=2&updated_since='.urlencode('2026-12-18T09:00:00+08:00');
        $pages = [];

        // Capped so a broken link can't loop forever.
        while ($url !== null && count($pages) < 10) {
            $response = $this->getJson($url)->assertOk();
            $pages[] = array_column($response->json('data'), 'id');
            $url = $response->json('next_page_url');
        }

        $ids = array_merge(...$pages);

        expect($url)->toBeNull()
            ->and(max(array_map(count(...), $pages)))->toBeLessThanOrEqual(2)
            ->and($ids)->toEqualCanonicalizing($matching->all())
            ->and($ids)->not->toContain($older->id);
    });
});

it('tags only property items as ICT when the seeder runs', function () {
    $ink = InventoryItems::factory()->create(['name' => 'Printer Ink Cartridge', 'is_property' => false]);
    $ink->inventoryCategory()->sync([]);
    Suppliers::factory()->create(['is_active' => true]);
    StorageLocations::factory()->create();
    User::factory()->create();
    app()->call([new PropertyItemsSeeder, 'run']);
    asPmss();

    $items = InventoryItems::query()->whereIn('id', collect($this->getJson('/api/v1/ict-items')->assertOk()->json('data'))->pluck('id'))->get();

    expect($items)->not->toBeEmpty()
        ->and($items->pluck('id'))->not->toContain($ink->id)
        ->and($items->every(fn ($item) => $item->is_property))->toBeTrue();
});

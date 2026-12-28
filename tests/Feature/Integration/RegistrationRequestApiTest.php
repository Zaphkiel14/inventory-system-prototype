<?php

use App\Models\AuditLogs;
use App\Models\InventoryCategories;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\PropertyRegistrationRequests;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/IntegrationHelpers.php';

beforeEach(function () {
    $this->travelTo('2026-12-18 10:00:00');
    $this->ict = ictCategory();
    $this->item = itemIn($this->ict);
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['registration-requests:create']);
});

function validRequest(array $overrides = []): array
{
    return [
        'external_ref' => 'PMSS-1001',
        'equipment_type_code' => 'LAPTOP',
        'description' => 'Laptop Computer 14"',
        'brand' => 'Dell',
        'model' => 'Latitude',
        'serial_number' => 'SN-1',
        'custodian_name' => 'Jane Requester',
        ...$overrides,
    ];
}

describe('auth', function () {
    it('gives 401 without a token', function () {
        // Fresh app so the acting user from beforeEach is not remembered.
        $this->refreshApplication();

        $this->postJson('/api/v1/property-registration-requests', validRequest())->assertUnauthorized();
        $this->getJson('/api/v1/property-registration-requests/1')->assertUnauthorized();
    });

    it('gives 403 for a token without the ability', function () {
        Sanctum::actingAs($this->user, ['ict-properties:read']);

        $this->postJson('/api/v1/property-registration-requests', validRequest())->assertForbidden();
        $this->getJson('/api/v1/property-registration-requests/1')->assertForbidden();
        expect(PropertyRegistrationRequests::count())->toBe(0);
    });

    it('gives 403 for an inactive user', function () {
        Sanctum::actingAs(User::factory()->inactive()->create(), ['registration-requests:create']);

        $this->postJson('/api/v1/property-registration-requests', validRequest())->assertForbidden();
        expect(PropertyRegistrationRequests::count())->toBe(0);
    });
});

describe('store', function () {
    it('creates a pending request owned by the token user', function () {
        $response = $this->postJson('/api/v1/property-registration-requests', validRequest(['inventory_item_id' => $this->item->id]))
            ->assertCreated()
            ->assertJsonPath('data.external_ref', 'PMSS-1001')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.inventory_item_id', $this->item->id)
            ->assertJsonPath('data.property_document_line_id', null)
            ->assertJsonPath('data.property_number', null);

        $stored = PropertyRegistrationRequests::sole();

        expect($stored->id)->toBe($response->json('data.id'))
            ->and($stored->created_by_user_id)->toBe($this->user->id)
            ->and($stored->source)->toBe('pmss')
            ->and(AuditLogs::query()->where('auditable_id', $stored->id)->where('auditable_type', $stored->getMorphClass())->exists())->toBeTrue();
    });

    it('validates the payload', function (array $overrides, string $field) {
        $this->postJson('/api/v1/property-registration-requests', validRequest($overrides))
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        expect(PropertyRegistrationRequests::count())->toBe(0);
    })->with([
        'missing external_ref' => [['external_ref' => null], 'external_ref'],
        'long external_ref' => [['external_ref' => str_repeat('a', 192)], 'external_ref'],
        'missing type code' => [['equipment_type_code' => null], 'equipment_type_code'],
        'long type code' => [['equipment_type_code' => str_repeat('a', 51)], 'equipment_type_code'],
        'missing description' => [['description' => null], 'description'],
        'long description' => [['description' => str_repeat('a', 256)], 'description'],
        'long brand' => [['brand' => str_repeat('a', 256)], 'brand'],
        'non-integer item' => [['inventory_item_id' => 'abc'], 'inventory_item_id'],
    ]);

    it('rejects an item that is not an ICT item', function () {
        $outside = itemIn(InventoryCategories::factory()->create(['is_active' => true]));

        $this->postJson('/api/v1/property-registration-requests', validRequest(['inventory_item_id' => $outside->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('inventory_item_id');
    });

    it('accepts a request without an item', function () {
        $this->postJson('/api/v1/property-registration-requests', validRequest())->assertCreated()->assertJsonPath('data.inventory_item_id', null);
    });

    it('returns the existing request unchanged for the same external_ref', function () {
        $first = $this->postJson('/api/v1/property-registration-requests', validRequest())->assertCreated();

        $again = $this->postJson('/api/v1/property-registration-requests', validRequest(['description' => 'Changed', 'brand' => 'HP']))
            ->assertOk();

        expect($again->json('data.id'))->toBe($first->json('data.id'))
            ->and($again->json('data.description'))->toBe('Laptop Computer 14"')
            ->and(PropertyRegistrationRequests::count())->toBe(1);
    });

    it('answers 409 when another token user already used the external_ref', function () {
        $this->postJson('/api/v1/property-registration-requests', validRequest())->assertCreated();

        Sanctum::actingAs(User::factory()->create(), ['registration-requests:create']);

        $this->postJson('/api/v1/property-registration-requests', validRequest(['description' => 'Other']))->assertStatus(409);
        expect(PropertyRegistrationRequests::count())->toBe(1);
    });

    it('ignores fields the client must not set', function () {
        $this->postJson('/api/v1/property-registration-requests', validRequest(['status' => 'accepted', 'reason' => 'x', 'reviewed_by' => 1, 'created_by_user_id' => 999]))
            ->assertCreated()->assertJsonPath('data.status', 'pending');

        expect(PropertyRegistrationRequests::sole())->reviewed_by->toBeNull()->created_by_user_id->toBe($this->user->id);
    });
});

describe('show', function () {
    it('keeps the line link null until the document is finalized, then shows it', function () {
        $document = PropertyDocuments::factory()->create();
        $line = PropertyDocumentLines::factory()->create([
            'property_document_id' => $document->id, 'inventory_item_id' => $this->item->id, 'property_number' => 'LV-0042',
        ]);
        $request = PropertyRegistrationRequests::factory()->accepted()->create([
            'created_by_user_id' => $this->user->id, 'property_document_line_id' => $line->id, 'inventory_item_id' => $this->item->id,
        ]);

        $this->getJson("/api/v1/property-registration-requests/{$request->id}")->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.property_document_line_id', null)
            ->assertJsonPath('data.property_number', null);

        $document->forceFill(['status' => 'active', 'finalized_at' => now(), 'document_number' => 'SPLV-2026-12-001'])->save();

        $this->getJson("/api/v1/property-registration-requests/{$request->id}")->assertOk()
            ->assertJsonPath('data.property_document_line_id', $line->id)
            ->assertJsonPath('data.property_number', 'LV-0042');
    });

    it('shows a rejected request with its reason', function () {
        $request = PropertyRegistrationRequests::factory()->rejected()->create(['created_by_user_id' => $this->user->id]);

        $this->getJson("/api/v1/property-registration-requests/{$request->id}")->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reason', 'Not hospital property.');
    });

    it("answers 404 for another token user's request", function () {
        $request = PropertyRegistrationRequests::factory()->create(['created_by_user_id' => User::factory()->create()->id]);

        $this->getJson("/api/v1/property-registration-requests/{$request->id}")->assertNotFound();
        $this->getJson('/api/v1/property-registration-requests/999999')->assertNotFound();
    });
});

<?php

use App\Enums\AuditAction;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Livewire\PropertyManagement\PropertyDocumentEditor;
use App\Livewire\PropertyManagement\RegistrationRequests;
use App\Models\AuditLogs;
use App\Models\InventoryCategories;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\PropertyRegistrationRequests;
use App\Models\User;
use App\Support\IntegrationSettings;
use Livewire\Livewire;

require_once __DIR__.'/IntegrationHelpers.php';

beforeEach(function () {
    fakeAreaHierarchy();
    $this->travelTo('2026-12-18 10:00:00');
    $this->reviewer = User::factory()->create();
    $this->actingAs($this->reviewer);
    IntegrationSettings::setRegistrationRequestsVisible(true);
    $this->ict = ictCategory();
    $this->item = itemIn($this->ict, ['unit' => 'Unit']);
    $this->pending = PropertyRegistrationRequests::factory()->create([
        'description' => 'Laptop Computer 14"', 'brand' => 'Dell', 'model' => 'Latitude', 'serial_number' => 'SN-77',
        'custodian_name' => 'Jane Requester', 'location_text' => 'Emergency Unit', 'property_number_claimed' => 'LV-0099',
    ]);
});

describe('page', function () {
    it('needs a signed-in user', function () {
        auth()->logout();

        $this->get(route('property-management.registration-requests'))->assertRedirect();
    });

    it('shows pending requests by default and filters by status', function () {
        PropertyRegistrationRequests::factory()->rejected()->create(['description' => 'Rejected thing']);

        $this->get(route('property-management.registration-requests'))->assertOk()
            ->assertSee('Laptop Computer 14&quot;', false)->assertDontSee('Rejected thing');

        Livewire::test(RegistrationRequests::class)
            ->assertSet('status', 'pending')
            ->set('status', 'rejected')
            ->assertSee('Rejected thing')->assertDontSee('SN-77')
            ->set('status', '')
            ->assertSee('Rejected thing')->assertSee('SN-77');
    });
});

describe('accept', function () {
    it('creates one draft ICS with a prefilled line and links it', function () {
        Livewire::test(RegistrationRequests::class)
            ->call('accept', $this->pending->id, 'ics', 'splv', $this->item->id)
            ->assertHasNoErrors()
            ->assertDispatched('request-accepted')
            ->assertDispatched('edit-property-document');

        $document = PropertyDocuments::sole();
        $line = $document->lines()->sole();
        $request = $this->pending->fresh();

        expect($document->type)->toBe(PropertyDocumentType::Ics)
            ->and($document->status)->toBe(PropertyDocumentStatus::Draft)
            ->and($document->to_name)->toBe('Jane Requester')
            ->and($document->location_area_id)->toBe(11)
            ->and($line->item_name)->toBe('Laptop Computer 14"')
            ->and($line->brand)->toBe('Dell')
            ->and($line->model)->toBe('Latitude')
            ->and($line->serial_number)->toBe('SN-77')
            ->and($line->property_number)->toBe('LV-0099')
            ->and($line->inventory_item_id)->toBe($this->item->id)
            ->and($request->status->value)->toBe('accepted')
            ->and($request->property_document_line_id)->toBe($line->id)
            ->and($request->inventory_item_id)->toBe($this->item->id)
            ->and($request->reviewed_by)->toBe($this->reviewer->id)
            ->and($request->reviewed_at)->not->toBeNull();
    });

    it('splits the location text into the document area and location detail', function (string $text, ?int $areaId, string $detail) {
        $this->pending->update(['location_text' => $text]);

        Livewire::test(RegistrationRequests::class)
            ->call('accept', $this->pending->id, 'par', null, $this->item->id)
            ->assertHasNoErrors();

        $document = PropertyDocuments::sole();

        expect($document->location_area_id)->toBe($areaId)
            ->and((string) $document->location_detail)->toBe($detail);
    })->with([
        'area only' => ['Emergency Unit', 11, ''],
        'area and room' => ['Emergency Unit, Room 2', 11, 'Room 2'],
        'room with a comma' => ['emergency unit, Building B, Room 2', 11, 'Building B, Room 2'],
        'unknown area' => ['Old Warehouse, Room 2', null, 'Old Warehouse, Room 2'],
    ]);

    it('can draft a PAR', function () {
        Livewire::test(RegistrationRequests::class)->call('accept', $this->pending->id, 'par', null, $this->item->id)->assertHasNoErrors();

        expect(PropertyDocuments::sole()->type)->toBe(PropertyDocumentType::Par);
    });

    it('audits the acceptance', function () {
        Livewire::test(RegistrationRequests::class)->call('accept', $this->pending->id, 'par', null, $this->item->id);

        $log = AuditLogs::query()
            ->where('auditable_type', $this->pending->getMorphClass())->where('auditable_id', $this->pending->id)
            ->where('action', AuditAction::Updated)->latest('id')->first();

        expect($log)->not->toBeNull()
            ->and(json_encode($log->new_values))->toContain('accepted');
    });

    it('needs an ICT inventory item', function (callable $itemId) {
        Livewire::test(RegistrationRequests::class)
            ->call('accept', $this->pending->id, 'par', null, $itemId($this))
            ->assertHasErrors('inventoryItemId');

        expect(PropertyDocuments::count())->toBe(0)->and($this->pending->fresh()->isPending())->toBeTrue();
    })->with([
        'zero' => [fn () => 0],
        'item outside ICT' => [fn ($t) => itemIn(InventoryCategories::factory()->create(['is_active' => true]))->id],
    ]);

    it('needs a class for an ICS and a known type', function () {
        Livewire::test(RegistrationRequests::class)
            ->call('accept', $this->pending->id, 'ics', null, $this->item->id)->assertHasErrors('icsClass')
            ->call('accept', $this->pending->id, 'ics', 'ppe', $this->item->id)->assertHasErrors('icsClass')
            ->call('accept', $this->pending->id, 'ris', null, $this->item->id)->assertHasErrors('type');

        expect(PropertyDocuments::count())->toBe(0);
    });

    it('cannot be decided twice and drafts no second document', function () {
        $page = Livewire::test(RegistrationRequests::class)->call('accept', $this->pending->id, 'par', null, $this->item->id);

        $page->call('accept', $this->pending->id, 'par', null, $this->item->id)->assertHasErrors('request');
        $page->call('reject', $this->pending->id, 'Too late to reject')->assertHasErrors('request');

        expect(PropertyDocuments::count())->toBe(1)->and($this->pending->fresh()->status->value)->toBe('accepted');
    });

    it('refuses an already rejected request', function () {
        $rejected = PropertyRegistrationRequests::factory()->rejected()->create();

        Livewire::test(RegistrationRequests::class)->call('accept', $rejected->id, 'par', null, $this->item->id)->assertHasErrors('request');

        expect(PropertyDocuments::count())->toBe(0);
    });
});

describe('reject', function () {
    it('records the reason, reviewer and an audit entry', function () {
        Livewire::test(RegistrationRequests::class)
            ->call('reject', $this->pending->id, '  Not hospital property  ')
            ->assertHasNoErrors()->assertDispatched('request-rejected');

        $request = $this->pending->fresh();
        $log = AuditLogs::query()
            ->where('auditable_type', $request->getMorphClass())->where('auditable_id', $request->id)
            ->where('action', AuditAction::Updated)->latest('id')->first();

        expect($request->status->value)->toBe('rejected')
            ->and($request->reason)->toBe('Not hospital property')
            ->and($request->reviewed_by)->toBe($this->reviewer->id)
            ->and($log?->reason)->toBe('Not hospital property');
    });

    it('needs a reason of at least five characters', function (string $reason) {
        Livewire::test(RegistrationRequests::class)->call('reject', $this->pending->id, $reason)->assertHasErrors('reason');

        expect($this->pending->fresh()->isPending())->toBeTrue();
    })->with(['empty' => [''], 'blank' => ['     '], 'short' => ['nope']]);

    it('cannot be decided twice', function () {
        $page = Livewire::test(RegistrationRequests::class)->call('reject', $this->pending->id, 'Not ours at all');

        $page->call('reject', $this->pending->id, 'A different reason')->assertHasErrors('request');

        expect($this->pending->fresh()->reason)->toBe('Not ours at all');
    });

    it('cannot reject an accepted request', function () {
        $accepted = PropertyRegistrationRequests::factory()->accepted()->create();

        Livewire::test(RegistrationRequests::class)->call('reject', $accepted->id, 'Changed my mind')->assertHasErrors('request');

        expect($accepted->fresh()->status->value)->toBe('accepted');
    });
});

describe('property number clash on accept', function () {
    it('keeps the claimed number when it is free, with the LV- lead on an ICS', function () {
        $this->pending->update(['property_number_claimed' => '0100']);

        Livewire::test(RegistrationRequests::class)
            ->call('accept', $this->pending->id, 'ics', 'splv', $this->item->id)
            ->assertNotDispatched('toast-show');

        expect(PropertyDocuments::sole()->lines()->sole()->property_number)->toBe('LV-0100');
    });
    it('leaves the number blank with a warning when it is taken, ignoring case', function (string $claimed, string $type, ?string $class, string $existing) {
        PropertyDocumentLines::factory()->create(['property_number' => $existing]);
        $this->pending->update(['property_number_claimed' => $claimed]);

        Livewire::test(RegistrationRequests::class)
            ->call('accept', $this->pending->id, $type, $class, $this->item->id)
            ->assertHasNoErrors()
            ->assertDispatched('toast-show', fn (string $event, array $params) => $params['dataset']['variant'] === 'warning'
                && str_contains(json_encode($params['slots']), "Property number {$claimed} is already used; enter one in the editor."));

        $request = $this->pending->fresh();
        $line = PropertyDocumentLines::query()->findOrFail($request->property_document_line_id);

        expect($line->property_number)->toBeNull()->and($request->status->value)->toBe('accepted');
    })->with([
        'par exact' => ['PAR-0001', 'par', null, 'PAR-0001'],
        'par other case' => ['par-0001', 'par', null, 'PAR-0001'],
        'ics with lead stored' => ['0099', 'ics', 'splv', 'LV-0099'],
        'ics lowercase' => ['0099', 'ics', 'splv', 'lv-0099'],
    ]);
});

describe('reopening on line delete', function () {
    function acceptedInto(object $test, string $type = 'par'): array
    {
        Livewire::test(RegistrationRequests::class)->call('accept', $test->pending->id, $type, $type === 'ics' ? 'splv' : null, $test->item->id);

        $request = $test->pending->fresh();

        return [$request, PropertyDocumentLines::query()->findOrFail($request->property_document_line_id)];
    }

    it('sends the request back to pending when the draft line is deleted', function () {
        [$request, $line] = acceptedInto($this);

        $line->delete();

        $request->refresh();
        $log = AuditLogs::query()->where('auditable_type', $request->getMorphClass())->where('auditable_id', $request->id)
            ->where('reason', 'Draft line removed; request reopened')->first();

        expect($request->status->value)->toBe('pending')
            ->and($request->property_document_line_id)->toBeNull()
            ->and($request->reviewed_by)->toBeNull()
            ->and($request->reviewed_at)->toBeNull()
            ->and($log)->not->toBeNull();
    });

    it('reopens when the draft document is deleted through the editor', function () {
        [$request] = acceptedInto($this);
        $document = PropertyDocuments::sole();

        Livewire::test(PropertyDocumentEditor::class)->call('edit', $document->id)->call('deleteDraft');

        expect(PropertyDocuments::count())->toBe(0)->and($request->fresh()->isPending())->toBeTrue();
    });

    it('reopens when the line is removed in the editor and saved', function () {
        [$request] = acceptedInto($this);
        $document = PropertyDocuments::sole();

        Livewire::test(PropertyDocumentEditor::class)
            ->call('edit', $document->id)->call('addLine')->call('removeLine', 0)->set('form.lines.0.item_name', 'Second line')->set('form.lines.0.unit', 'Unit')->set('form.lines.0.unit_cost', '10')->call('save')->assertHasNoErrors();

        expect($request->fresh()->isPending())->toBeTrue();
    });

    it('does not touch requests tied to other lines or already decided', function () {
        [$request] = acceptedInto($this);
        $other = PropertyDocumentLines::factory()->create();
        $rejected = PropertyRegistrationRequests::factory()->rejected()->create();

        $other->delete();

        expect($request->fresh()->status->value)->toBe('accepted')->and($rejected->fresh()->status->value)->toBe('rejected');
    });

    it('cannot reopen through a finalized line, which cannot be deleted', function () {
        [$request, $line] = acceptedInto($this);
        $line->document->forceFill(['status' => 'active', 'finalized_at' => now(), 'document_number' => 'PAR-2026-12-001'])->save();

        expect(fn () => $line->fresh()->delete())->toThrow(LogicException::class);
        expect($request->fresh()->status->value)->toBe('accepted');
    });
});

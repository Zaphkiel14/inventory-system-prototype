<?php

use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentType;
use App\Models\InventoryTransactions;
use App\Models\IssuedPropertyUnits;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\StockIssuances;
use App\Services\Property\PropertyDocumentDrafter;

beforeEach(function () {
    $this->travelTo('2026-11-27 09:00:00');
});

/**
 * Every draft document, oldest first, as [type, ICS class, issuance id, number of lines].
 *
 * @return list<array{0: PropertyDocumentType, 1: ?PropertyClass, 2: int, 3: int}>
 */
function pendingCommandDrafts(): array
{
    return PropertyDocuments::query()
        ->drafts()
        ->withCount('lines')
        ->orderBy('id')
        ->get()
        ->map(fn (PropertyDocuments $document) => [$document->type, $document->ics_class, (int) $document->stock_issuance_id, $document->lines_count])
        ->all();
}

it('drafts documents for every issuance with stranded property units', function () {
    // The factory builds each unit on its own issuance, with no document line.
    $ppe = IssuedPropertyUnits::factory()->ofClass(PropertyClass::Ppe)->create();
    $splv = IssuedPropertyUnits::factory()->ofClass(PropertyClass::Splv)->create();
    $ppeIssuance = StockIssuances::findOrFail($ppe->stockIssuanceBatch->stockIssuanceItem->stock_issuance_id);
    $splvIssuance = StockIssuances::findOrFail($splv->stockIssuanceBatch->stockIssuanceItem->stock_issuance_id);
    $ledgerRows = InventoryTransactions::count();

    $this->artisan('property:draft-pending')
        ->expectsOutputToContain($ppeIssuance->issuance_number)
        ->expectsOutputToContain($splvIssuance->issuance_number)
        ->expectsOutput('Drafted 2 units across 2 issuances.')
        ->assertSuccessful();

    expect(pendingCommandDrafts())->toBe([
        [PropertyDocumentType::Par, null, $ppeIssuance->id, 1],
        [PropertyDocumentType::Ics, PropertyClass::Splv, $splvIssuance->id, 1],
    ])->and($ppeIssuance->pendingPropertyUnitsCount())->toBe(0)
        ->and($splvIssuance->pendingPropertyUnitsCount())->toBe(0)
        ->and(InventoryTransactions::count())->toBe($ledgerRows);
});

it('leaves issuances whose units are already on a document alone', function () {
    $drafted = IssuedPropertyUnits::factory()->ofClass(PropertyClass::Ppe)->create();
    $draftedIssuance = StockIssuances::findOrFail($drafted->stockIssuanceBatch->stockIssuanceItem->stock_issuance_id);
    app(PropertyDocumentDrafter::class)->forIssuance($draftedIssuance);
    $stranded = IssuedPropertyUnits::factory()->ofClass(PropertyClass::Sphv)->create();
    $strandedIssuance = StockIssuances::findOrFail($stranded->stockIssuanceBatch->stockIssuanceItem->stock_issuance_id);

    $this->artisan('property:draft-pending')
        ->expectsOutputToContain($strandedIssuance->issuance_number)
        ->doesntExpectOutputToContain($draftedIssuance->issuance_number)
        ->assertSuccessful();

    expect(pendingCommandDrafts())->toBe([
        [PropertyDocumentType::Par, null, $draftedIssuance->id, 1],
        [PropertyDocumentType::Ics, PropertyClass::Sphv, $strandedIssuance->id, 1],
    ]);
});

it('changes nothing on a second run and says there is nothing to draft', function () {
    IssuedPropertyUnits::factory()->ofClass(PropertyClass::Ppe)->create();
    $this->artisan('property:draft-pending')->assertSuccessful();
    $before = [PropertyDocuments::count(), PropertyDocumentLines::count()];

    $this->artisan('property:draft-pending')
        ->expectsOutputToContain('Nothing to draft')
        ->assertSuccessful();

    expect([PropertyDocuments::count(), PropertyDocumentLines::count()])->toBe($before);
});

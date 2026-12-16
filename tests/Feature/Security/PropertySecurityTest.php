<?php

use App\Livewire\PropertyManagement\InventoryCustodianSlips;
use App\Models\IssuedPropertyUnits;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\User;
use App\Services\Property\PropertyDocumentPrint;
use Livewire\Livewire;

test('serial numbers that only differ by unicode look-alikes or hidden characters normalize the same', function (string $lookalike) {
    expect(IssuedPropertyUnits::normalizeSerial($lookalike))
        ->toBe(IssuedPropertyUnits::normalizeSerial('SN-001'));
})->with([
    'fullwidth letters' => 'ＳＮ-001',
    'zero-width space' => "SN-\u{200B}001",
    'non-breaking space padding' => "\u{00A0}SN-001\u{00A0}",
    'byte order mark' => "\u{FEFF}SN-001",
    'soft hyphen' => "SN\u{00AD}-001",
    'tab and newline padding' => "\tSN-001\n",
    'upper case' => 'sn-001',
]);

test('serial normalizing keeps genuinely different serials apart and treats blanks as empty', function () {
    expect(IssuedPropertyUnits::normalizeSerial('SN-001'))->not->toBe(IssuedPropertyUnits::normalizeSerial('SN-002'))
        ->and(IssuedPropertyUnits::normalizeSerial('SN 001'))->not->toBe(IssuedPropertyUnits::normalizeSerial('SN001'))
        ->and(IssuedPropertyUnits::normalizeSerial("SN \u{00A0} 001"))->toBe('sn 001')
        ->and(IssuedPropertyUnits::normalizeSerial("  \u{200B}\u{00A0} "))->toBeNull()
        ->and(IssuedPropertyUnits::normalizeSerial(null))->toBeNull();
});

/*
 * Batch printing of ICS/PAR documents.
 */

test('guests cannot batch print property documents', function () {
    $this->get(route('property-management.documents.batch-pdf', ['type' => 'ics', 'ids' => '1']))
        ->assertRedirect(route('login'));
});

test('array and junk batch print query values are refused without a server error', function (string $query) {
    $this->actingAs(User::factory()->create());
    PropertyDocuments::factory()->ics()->finalized()->create();

    $this->get(route('property-management.documents.batch-pdf').'?'.$query)->assertNotFound();
})->with([
    'array ids' => 'type=ics&ids[]=1',
    'nested ids' => 'type=ics&ids[a][b]=1',
    'array type' => 'type[]=ics&ids=1',
    'zero, negative and text ids' => 'type=ics&ids=0,-1,abc',
    'overflowing id' => 'type=ics&ids=99999999999999999999999',
]);

test('document text is escaped in the batch print views', function (string $view) {
    $payload = '"><img src="http://evil.test/x"><script type="text/php">1</script>';
    $document = PropertyDocuments::factory()->ics()->finalized()->create([
        'document_number' => 'N'.$payload,
        'fund_cluster' => $payload,
        'from_name' => $payload,
        'to_name' => $payload,
        'to_position' => $payload,
    ]);
    PropertyDocumentLines::factory()->for($document, 'document')->create([
        'item_name' => $payload,
        'item_type' => $payload,
        'unit' => $payload,
        'brand' => $payload,
        'model' => $payload,
        'serial_number' => $payload,
        'property_number' => $payload,
    ]);

    $html = view($view, ['documents' => [PropertyDocumentPrint::for($document->fresh())]])->render();

    expect($html)->not->toContain('<img src="http://evil.test')
        ->not->toContain('<script');
})->with(['pdf.ics-batch', 'pdf.par-batch']);

test('the PDF renderer cannot fetch remote files or run PHP', function () {
    expect(config('dompdf.options.enable_remote'))->toBeFalse()
        ->and(config('dompdf.options.enable_php'))->toBeFalse();
});

test('nested values in a tampered selection are ignored', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(InventoryCustodianSlips::class)
        ->set('selected', [[[1]], ['a' => [2]]])
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf');
});

test('an out of range number in a tampered selection is ignored', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(InventoryCustodianSlips::class)
        ->set('selected', [1.0E+30])
        ->call('printSelected')
        ->assertHasErrors('selected');
});

test('a batch with too many lines is refused before rendering', function () {
    $this->actingAs(User::factory()->create());
    $ids = PropertyDocuments::factory()->ics()->finalized()->count(50)
        ->sequence(fn ($sequence) => ['document_number' => 'BIG-'.$sequence->index])
        ->create()
        ->each(fn (PropertyDocuments $document) => PropertyDocumentLines::factory()->count(40)->for($document, 'document')->create())
        ->modelKeys();

    $this->get(route('property-management.documents.batch-pdf', ['type' => 'ics', 'ids' => implode(',', $ids)]))
        ->assertUnprocessable();
});

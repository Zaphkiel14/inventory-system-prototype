<?php

use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\PropertyTags;
use App\Models\StickerSheetProfiles;
use App\Services\Property\PropertyTagSheet;
use App\Services\Property\TagQrCode;
use App\Services\Property\TagTextFitter;
use App\Support\DocumentLogo;
use App\Support\PropertySettings;

beforeEach(function () {
    $this->travelTo('2026-11-27 09:00:00');
});

it('prints the hospital seal as the tag logo', function (Closure $sheet) {
    expect($sheet()['logo'])
        ->not->toBeNull()
        ->toBe(DocumentLogo::dataUri(DocumentLogo::RIS_LEFT));
})->with([
    'a sheet of tags' => [fn () => PropertyTagSheet::forTags(StickerSheetProfiles::default(), [PropertyTags::factory()->create()->id])],
    'blank stickers' => [fn () => PropertyTagSheet::blank(StickerSheetProfiles::default(), 2)],
]);

it('renders the agency header, the split entity name and the revision box on every tag', function (Closure $sheet, int $tags) {
    $html = view('pdf.property-tags', $sheet())->render();

    foreach ([
        'Republic of the Philippines',
        'Department of Health',
        'Eastern Visayas',
        '>Governor Benjamin T. Romualdez General Hospital<',
        '>and Schistosomiasis Center<',
        'PROPERTY TAG',
        'Rev 0',
        '21 November 2022',
    ] as $text) {
        expect(substr_count($html, $text))->toBe($tags, "\"{$text}\" should appear once per tag");
    }
})->with([
    'a sheet of tags' => [fn () => PropertyTagSheet::forTags(StickerSheetProfiles::default(), PropertyTags::factory()->count(3)->create()->modelKeys()), 3],
    'blank stickers' => [fn () => PropertyTagSheet::blank(StickerSheetProfiles::default(), 2), 2],
]);

it('uses the entity name from property settings, escaped', function () {
    PropertySettings::setEntityName('Leyte Provincial Hospital & Medical Center of Tacloban City and Allied Health Annex');

    $html = view('pdf.property-tags', PropertyTagSheet::blank(StickerSheetProfiles::default(), 1))->render();

    expect($html)
        ->toContain('>Leyte Provincial Hospital &amp; Medical Center of Tacloban City<')
        ->toContain('>and Allied Health Annex<')
        ->not->toContain('Hospital & Medical')
        ->not->toContain('Governor Benjamin T. Romualdez');
});

it('prints a long value as the lines the fitter chose for the value box', function () {
    $item = 'Refrigerator, Two-door Inverter, Frost-free, 9.1 cu ft, with ice maker and water dispenser';
    $line = PropertyDocumentLines::factory()->create(['item_name' => $item, 'item_type' => null]);
    $profile = StickerSheetProfiles::default();
    $sheet = PropertyTagSheet::forTags($profile, [PropertyTags::factory()->create(['property_document_line_id' => $line->id])->id]);
    $slot = $sheet['sheets'][0][0];

    $fit = TagTextFitter::fitForTag($item, $slot['width_mm'], $slot['height_mm']);
    $html = view('pdf.property-tags', $sheet)->render();

    expect($fit['lines'])->toHaveCount(2)
        ->and(2 * $fit['size_pt'] * TagTextFitter::RENDERED_LINE_EM * TagTextFitter::PT_TO_MM)
        ->toBeLessThanOrEqual(TagTextFitter::boxHeightFor($slot['height_mm'], TagTextFitter::scaleFor($slot['width_mm'], $slot['height_mm'])))
        ->and($html)->toContain('font-size: '.round($fit['size_pt'], 2).'pt');

    foreach ($fit['lines'] as $fittedLine) {
        expect($html)->toContain('>'.e($fittedLine).'</div>');
    }
});

it('prints every header line at the size the entity name was fitted to', function (?string $name) {
    if ($name !== null) {
        PropertySettings::setEntityName($name);
    }
    $sheet = PropertyTagSheet::blank(StickerSheetProfiles::default(), 1);
    $slot = $sheet['sheets'][0][0];
    $fit = TagTextFitter::headerNameLines(PropertySettings::entityName(), $slot['width_mm'], $slot['height_mm']);

    $html = view('pdf.property-tags', $sheet)->render();

    expect($fit['lines'])->not->toBeEmpty();

    foreach (['Republic of the Philippines', 'Department of Health', 'Eastern Visayas', ...$fit['lines']] as $text) {
        expect(preg_match('/font-size: ([\d.]+)pt;[^"]*">'.preg_quote(e($text), '/').'</', $html, $match))->toBe(1, "\"{$text}\" is not a header line")
            ->and((float) $match[1])->toBe(round($fit['size_pt'], 2), "\"{$text}\" is not at the fitted header size");
    }
})->with([
    'the default name at the base size' => [null],
    'a long name shrunk below the base size' => [trim(str_repeat('Eastern Visayas Regional Medical Center ', 4))],
]);

it('shrinks the header for a name too long for two lines at the base size', function () {
    $fit = TagTextFitter::headerNameLines(trim(str_repeat('Eastern Visayas Regional Medical Center ', 4)), 95, 54);

    expect($fit['size_pt'])->toBeLessThan(TagTextFitter::HEADER_PT * TagTextFitter::scaleFor(95, 54));
});

/**
 * Each white header line as "style text", in print order.
 *
 * @return list<string>
 */
function headerLines(string $html): array
{
    preg_match_all('/<div style="(font-size: [\d.]+pt; font-weight: bold; color: #FFFFFF;[^"]*)">([^<]*)</', $html, $matches);

    return array_map(fn (string $style, string $text) => "{$style} {$text}", $matches[1], $matches[2]);
}

/**
 * Matches the field rows table drawn at the given width.
 */
function rowsTablePattern(float $width): string
{
    return '/<table style="width: '.preg_quote((string) round($width, 3), '/').'mm;[^"]*table-layout: fixed/';
}

/**
 * The yellow outer box of a tag drawn at the given size.
 */
function tagBoxStyle(float $width, float $height): string
{
    return 'width: '.round($width, 3).'mm; height: '.round($height, 3).'mm; overflow: hidden; background-color: #FACC15';
}

it('draws no QR panel and keeps the full slot width while the switch is off', function () {
    $line = PropertyDocumentLines::factory()->create(['property_number' => '2026-11-001']);
    $sheet = PropertyTagSheet::forTags(StickerSheetProfiles::default(), [PropertyTags::factory()->create(['property_document_line_id' => $line->id])->id]);
    $slot = $sheet['sheets'][0][0];

    $html = view('pdf.property-tags', $sheet)->render();

    expect($html)
        ->not->toContain('data:image/svg+xml')
        ->toContain(tagBoxStyle($slot['width_mm'], $slot['height_mm']))
        ->toMatch(rowsTablePattern(TagTextFitter::rowsTableWidthFor($slot['width_mm'], $slot['height_mm'], false)));
});

it('draws the QR, label and escaped number inside a full-width tag while the switch is on', function (Closure $document, string $label) {
    $number = 'A&B-001';
    $line = PropertyDocumentLines::factory()->create(['property_document_id' => $document(), 'property_number' => $number]);
    $tagIds = [PropertyTags::factory()->create(['property_document_line_id' => $line->id])->id];
    $profile = StickerSheetProfiles::default();
    $offHtml = view('pdf.property-tags', PropertyTagSheet::forTags($profile, $tagIds))->render();
    PropertySettings::setTagQrEnabled(true);

    $sheet = PropertyTagSheet::forTags($profile, $tagIds);
    $slot = $sheet['sheets'][0][0];
    $html = view('pdf.property-tags', $sheet)->render();

    $rowsWidth = TagTextFitter::rowsTableWidthFor($slot['width_mm'], $slot['height_mm'], true);
    expect($rowsWidth)->toBeLessThan(TagTextFitter::rowsTableWidthFor($slot['width_mm'], $slot['height_mm'], false))
        ->and($slot['content']['number_label'])->toBe($label)
        ->and($html)->toContain(tagBoxStyle($slot['width_mm'], $slot['height_mm']))
        ->toMatch(rowsTablePattern($rowsWidth))
        ->toContain('src="'.TagQrCode::dataUri($number).'"')
        ->not->toContain($number)
        // Once more than without the QR box, as the rows already print the number.
        ->and(substr_count($html, e($number)))->toBe(substr_count($offHtml, e($number)) + 1)
        ->and(substr_count($html, $label))->toBe(substr_count($offHtml, $label) + 1);
})->with([
    'an ICS tag' => [fn () => PropertyDocuments::factory()->ics()->create()->id, 'Inventory Item No.'],
    'a PAR tag' => [fn () => PropertyDocuments::factory()->par()->create()->id, 'Property No.'],
]);

it('gives each tag on a sheet the QR of its own number, and none to a tag without one', function () {
    $numbers = ['SPLV-2026-11-001', null, '', 'SPLV-2026-11-002'];
    $tagIds = array_map(fn (?string $number) => PropertyTags::factory()->create([
        'property_document_line_id' => PropertyDocumentLines::factory()->create(['property_number' => $number])->id,
    ])->id, $numbers);
    PropertySettings::setTagQrEnabled(true);

    $html = view('pdf.property-tags', PropertyTagSheet::forTags(StickerSheetProfiles::default(), $tagIds))->render();

    expect(substr_count($html, 'data:image/svg+xml'))->toBe(2)
        ->and($html)
        ->toContain('src="'.TagQrCode::dataUri('SPLV-2026-11-001').'"')
        ->toContain('src="'.TagQrCode::dataUri('SPLV-2026-11-002').'"');
});

it('fits values to the narrowed rows while the switch is on', function () {
    $item = 'Refrigerator, Two-door Inverter, Frost-free, 9.1 cu ft, with ice maker and water dispenser';
    $line = PropertyDocumentLines::factory()->create(['item_name' => $item, 'item_type' => null]);
    PropertySettings::setTagQrEnabled(true);

    $sheet = PropertyTagSheet::forTags(StickerSheetProfiles::default(), [PropertyTags::factory()->create(['property_document_line_id' => $line->id])->id]);
    $slot = $sheet['sheets'][0][0];
    $html = view('pdf.property-tags', $sheet)->render();

    $fit = TagTextFitter::fitForTag($item, $slot['width_mm'], $slot['height_mm'], qr: true);
    expect($fit)->not->toBe(TagTextFitter::fitForTag($item, $slot['width_mm'], $slot['height_mm']))
        ->and($html)->toContain('font-size: '.round($fit['size_pt'], 2).'pt');

    foreach ($fit['lines'] as $fittedLine) {
        expect($html)->toContain('>'.e($fittedLine).'</div>');
    }
});

it('prints the same header with the switch on as with it off', function () {
    PropertySettings::setEntityName(trim(str_repeat('Eastern Visayas Regional Medical Center ', 4)));
    $tagIds = [PropertyTags::factory()->create()->id];
    $profile = StickerSheetProfiles::default();
    $off = headerLines(view('pdf.property-tags', PropertyTagSheet::forTags($profile, $tagIds))->render());
    PropertySettings::setTagQrEnabled(true);

    $on = headerLines(view('pdf.property-tags', PropertyTagSheet::forTags($profile, $tagIds))->render());

    expect($off)->not->toBeEmpty()
        ->and($on)->toBe($off);
});

it('leaves the value fitting as it was before the QR option when qr is false', function (string $text, float $sizePt, array $lines) {
    $expected = ['size_pt' => $sizePt, 'lines' => $lines];

    expect(TagTextFitter::valueWidthFor(95, TagTextFitter::scaleFor(95, 54), false))->toEqualWithDelta(59.0233, 0.0001)
        ->and(TagTextFitter::fitForTag($text, 95, 54, qr: false))->toEqual($expected)
        ->and(TagTextFitter::fitForTag($text, 95, 54))->toEqual($expected);
})->with([
    'a short number' => ['SPLV-2026-11-001', 7.36, ['SPLV-2026-11-001']],
    'a one-line item' => ['Refrigerator, Two-door Inverter, Frost-free', 6.11, ['Refrigerator, Two-door Inverter, Frost-free']],
    'a two-line item' => [
        'Refrigerator, Two-door Inverter, Frost-free, 9.1 cu ft, with ice maker and water dispenser',
        4.16,
        ['Refrigerator, Two-door Inverter, Frost-free, 9.1 cu ft, with ice', 'maker and water dispenser'],
    ],
]);

it('draws no QR image on blank stickers while the switch is on', function () {
    PropertySettings::setTagQrEnabled(true);

    $html = view('pdf.property-tags', PropertyTagSheet::blank(StickerSheetProfiles::default(), 2))->render();

    expect($html)->not->toContain('data:image/svg+xml');
});

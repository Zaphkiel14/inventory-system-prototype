<?php

use App\Models\PropertyDocumentLines;
use App\Models\PropertyTags;
use App\Models\StickerSheetProfiles;
use App\Services\Property\PropertyTagSheet;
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

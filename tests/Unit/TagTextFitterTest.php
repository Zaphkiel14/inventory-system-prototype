<?php

use App\Services\Property\TagTextFitter;

/*
 * At the 90 × 55 mm reference size (scale 1) the field table is 84 mm wide,
 * the value column 55.52 mm, a row pitch 33.5 / 7 mm and its white box 0.6 mm
 * shorter, which caps two-line text at about 4.23 pt.
 */

it('scales from the 90 × 55 mm reference tag by the tighter side', function () {
    expect(TagTextFitter::scaleFor(90, 55))->toBe(1.0)
        ->and(TagTextFitter::scaleFor(95, 54))->toBe(54 / 55)
        ->and(TagTextFitter::tableWidthFor(90, 1.0))->toBe(84.0)
        ->and(round(TagTextFitter::valueWidthFor(90, 1.0), 2))->toBe(55.52)
        ->and(TagTextFitter::rowHeightFor(55, 1.0))->toBe(33.5 / 7)
        ->and(round(TagTextFitter::boxHeightFor(55, 1.0), 4))->toBe(round(33.5 / 7 - 0.6, 4))
        ->and(TagTextFitter::headerTextWidthFor(90, 1.0))->toBe(TagTextFitter::tableWidthFor(90, 1.0) - TagTextFitter::HEADER_LOGO_MM);
});

it('keeps short text on one line at the largest size', function () {
    expect(TagTextFitter::fitForTag('Electric Fan', 90, 55))
        ->toBe(['size_pt' => 7.5, 'lines' => ['Electric Fan']]);
});

it('returns no lines for empty text', function () {
    expect(TagTextFitter::fitForTag('   ', 90, 55))->toBe(['size_pt' => 7.5, 'lines' => []]);
});

it('wraps long text with spaces onto two lines at spaces', function () {
    $text = 'Refrigerator, Two-door Inverter, Frost-free, 9.1 cu ft, with ice maker and water dispenser';

    $fit = TagTextFitter::fitForTag($text, 90, 55);

    expect($fit['lines'])->toHaveCount(2)
        ->and(implode(' ', $fit['lines']))->toBe($text)
        ->and($fit['size_pt'])->toBeLessThanOrEqual(4.23)
        ->and($fit['size_pt'])->toBeGreaterThanOrEqual(3.8);
});

it('hard-cuts an unbroken 52-character serial across two lines', function () {
    $serial = str_repeat('AB12CD34EF', 5).'GH';

    $fit = TagTextFitter::fit($serial, 30.0, 1.0, 37 / 7);

    expect(mb_strlen($serial))->toBe(52)
        ->and($fit['lines'])->toHaveCount(2)
        ->and(implode('', $fit['lines']))->toBe($serial)
        ->and($fit['lines'][1])->not->toEndWith('…');
});

it('cuts overflowing text with an ellipsis at the minimum size', function () {
    $text = trim(str_repeat('Laboratory centrifuge accessory kit ', 8));

    $fit = TagTextFitter::fit($text, 30.0, 1.0, 37 / 7);

    expect($fit['size_pt'])->toBe(3.8)
        ->and($fit['lines'])->toHaveCount(2)
        ->and($fit['lines'][1])->toEndWith('…')
        ->and(mb_strlen($fit['lines'][1]))->toBeLessThanOrEqual(36);
});

it('never goes below the 3.8 pt minimum, scaled with the tag', function (string $text) {
    $scale = TagTextFitter::scaleFor(60, 36);
    $fit = TagTextFitter::fitForTag($text, 60, 36);

    expect($fit['size_pt'])->toBeGreaterThanOrEqual(TagTextFitter::floorPt(3.8 * $scale));
})->with([
    'short' => ['Fan'],
    'long words' => [trim(str_repeat('Stainless steel instrument trolley ', 10))],
    'unbroken' => [str_repeat('X', 400)],
]);

/**
 * How many characters of the entity name fit across the header text column at $sizePt.
 */
function headerCapacity(float $widthMm, float $heightMm, float $sizePt): int
{
    $textWidth = TagTextFitter::headerTextWidthFor($widthMm, TagTextFitter::scaleFor($widthMm, $heightMm));

    return (int) floor($textWidth / ($sizePt * TagTextFitter::CHAR_WIDTH_EM * TagTextFitter::PT_TO_MM));
}

describe('header entity name', function () {
    $defaultName = 'Governor Benjamin T. Romualdez General Hospital and Schistosomiasis Center';
    $defaultSplit = ['Governor Benjamin T. Romualdez General Hospital', 'and Schistosomiasis Center'];

    it('splits the default name before its last "and" at the base size', function (float $width, float $height, float $sizePt) use ($defaultName, $defaultSplit) {
        expect(TagTextFitter::headerNameLines($defaultName, $width, $height))
            ->toBe(['size_pt' => $sizePt, 'lines' => $defaultSplit]);
    })->with([
        'reference 90 × 55' => [90.0, 55.0, 4.8],
        'tiny 60 × 36' => [60.0, 36.0, 3.14],
    ]);

    it('collapses whitespace before splitting', function () use ($defaultSplit) {
        expect(TagTextFitter::headerNameLines("  Governor Benjamin T.  Romualdez\tGeneral Hospital\nand Schistosomiasis   Center ", 90, 55)['lines'])
            ->toBe($defaultSplit);
    });

    it('keeps a short name on one line at the base size', function () {
        expect(TagTextFitter::headerNameLines('Eastern Visayas Medical Center', 90, 55))
            ->toBe(['size_pt' => TagTextFitter::HEADER_PT, 'lines' => ['Eastern Visayas Medical Center']]);
    });

    it('returns no lines for an empty name', function () {
        expect(TagTextFitter::headerNameLines('   ', 90, 55)['lines'])->toBe([]);
    });

    it('wraps greedily when the name cannot split at "and"', function (string $name) {
        $capacity = headerCapacity(90, 55, TagTextFitter::HEADER_PT);

        expect(TagTextFitter::headerNameLines($name, 90, 55))
            ->toBe(['size_pt' => TagTextFitter::HEADER_PT, 'lines' => TagTextFitter::wrap($name, $capacity)])
            ->and(TagTextFitter::wrap($name, $capacity))->toHaveCount(2);
    })->with([
        'no "and"' => ['Eastern Visayas Regional Medical Center of Tacloban City, Leyte, Philippines Region VIII'],
        'the part before "and" is too long' => ['Eastern Visayas Regional Medical Center of Tacloban City, Leyte Province, Philippines and Annex'],
    ]);

    it('cuts an overlong name to two lines with an ellipsis at the minimum size', function () {
        $name = trim(str_repeat('Regional Medical Center ', 12));
        $capacity = headerCapacity(90, 55, TagTextFitter::MIN_PT);

        $fit = TagTextFitter::headerNameLines($name, 90, 55);

        expect($fit['size_pt'])->toBe(TagTextFitter::MIN_PT)
            ->and($fit['lines'])->toHaveCount(2)
            ->and($fit['lines'][1])->toEndWith('…')
            ->and(mb_strlen($fit['lines'][0]))->toBeLessThanOrEqual($capacity)
            ->and(mb_strlen($fit['lines'][1]))->toBeLessThanOrEqual($capacity);
    });

    it('never returns a name line wider than the header text column', function (string $name, array $tag) {
        $fit = TagTextFitter::headerNameLines($name, ...$tag);
        $capacity = headerCapacity(...[...$tag, $fit['size_pt']]);

        expect(count($fit['lines']))->toBeLessThanOrEqual(2);

        foreach ($fit['lines'] as $line) {
            expect(mb_strlen($line))->toBeLessThanOrEqual($capacity);
        }
    })->with([
        'default' => [$defaultName],
        'unbroken' => [str_repeat('X', 300)],
        'very long' => [trim(str_repeat('Regional Medical Center and ', 12))],
    ])->with([
        'reference 90 × 55' => [[90.0, 55.0]],
        'default sheet 95 × 54' => [[95.0, 54.0]],
        'tiny 60 × 36' => [[60.0, 36.0]],
    ]);
});

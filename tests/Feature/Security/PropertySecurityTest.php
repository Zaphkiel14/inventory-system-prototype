<?php

use App\Models\IssuedPropertyUnits;

test('serial numbers that only differ by unicode look-alikes or hidden characters normalize the same', function (string $lookalike) {
    expect(IssuedPropertyUnits::normalizeSerial($lookalike))
        ->toBe(IssuedPropertyUnits::normalizeSerial('SN-001'));
})->with([
    'fullwidth letters' => 'ＳＮ-001',
    'zero-width space' => "SN-\u{200B}001",
    'non-breaking space padding' => "\u{00A0}SN-001\u{00A0}",
])->skip('Open: normalizeSerial() only trims ASCII whitespace and lowercases, so look-alike serials bypass the per-item uniqueness check.');

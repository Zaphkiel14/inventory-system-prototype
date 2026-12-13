<?php

use App\Services\Property\TagQrCode;

it('makes no QR code for a blank number', function (string $number) {
    expect(TagQrCode::dataUri($number))->toBeNull();
})->with([
    'empty' => [''],
    'only whitespace' => ["  \t "],
]);

it('encodes a number as a base64 SVG data URI', function () {
    $uri = TagQrCode::dataUri('SPLV-2026-11-001');

    expect($uri)->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true))->toContain('<svg')
        ->and($uri)->not->toBe(TagQrCode::dataUri('SPLV-2026-11-002'));
});

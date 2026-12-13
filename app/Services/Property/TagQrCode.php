<?php

namespace App\Services\Property;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR code printed beside a property tag: the text as plain text, as an SVG
 * data URI dompdf can embed. It has no margin of its own, because the panel's
 * white padding is the quiet zone.
 *
 * Pure: no I/O.
 */
class TagQrCode
{
    public static function dataUri(?string $text): ?string
    {
        $text = (string) $text;

        if (trim($text) === '') {
            return null;
        }

        $writer = new Writer(new ImageRenderer(new RendererStyle(400, 0), new SvgImageBackEnd));
        $svg = $writer->writeString($text, 'UTF-8', ErrorCorrectionLevel::M());

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}

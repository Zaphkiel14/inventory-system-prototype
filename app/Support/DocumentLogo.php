<?php

namespace App\Support;

/**
 * Logos for printed documents (RIS, ICS, PAR, tags), as data URIs so dompdf
 * can draw them without fetching anything.
 */
final class DocumentLogo
{
    /** The GBTRGHSC seal, downscaled to 600 x 600 for print (the original is 9000 x 9000). */
    public const RIS_LEFT = 'gbtrghsc_logo_print.png';

    /** The Bagong Pilipinas logo. */
    public const RIS_RIGHT = 'bagong_pilipinas_logo.png';

    /**
     * `data:{mime};base64,…` of a file in public/ (default: the hospital logo
     * at MailLogo::PATH), or null when the file is missing.
     */
    public static function dataUri(?string $path = null): ?string
    {
        $file = public_path($path ?? MailLogo::PATH);

        if (! is_file($file) || ($contents = file_get_contents($file)) === false) {
            return null;
        }

        return 'data:'.self::mimeType($file).';base64,'.base64_encode($contents);
    }

    /**
     * Absolute path of a logo file in public/, or null when it is missing.
     */
    public static function path(?string $path = null): ?string
    {
        $file = public_path($path ?? MailLogo::PATH);

        return is_file($file) ? $file : null;
    }

    private static function mimeType(string $file): string
    {
        return match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            default => 'image/png',
        };
    }
}

<?php

namespace App\Services\Property;

/**
 * Memory and time for the ICS and PAR PDFs: long documents need far more
 * than PHP's web defaults to render.
 */
class PdfLimits
{
    private const MEMORY_LIMIT = '512M';

    private const TIME_LIMIT_SECONDS = 120;

    /** Raise the limits for this request; never lowers a higher or unlimited setting. */
    public static function raise(): void
    {
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($memory > 0 && $memory < ini_parse_quantity(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }

        $seconds = (int) ini_get('max_execution_time');

        if ($seconds > 0 && $seconds < self::TIME_LIMIT_SECONDS) {
            set_time_limit(self::TIME_LIMIT_SECONDS);
        }
    }
}

<?php

namespace App\Services\Property;

use App\Models\RequisitionItems;

/**
 * Limits of a RIS batch print, shared by the list pages and the PDF
 * controller: the render cost grows with the requisitions and their lines.
 */
class RisBatch
{
    /** Most requisitions in one batch print. */
    public const int MAX_SELECTION = 50;

    /** Most lines, over all requisitions, in one batch print. */
    public const int MAX_LINES = 200;

    /**
     * @param  array<int, int>  $ids  requisition ids
     */
    public static function lineCount(array $ids): int
    {
        return RequisitionItems::query()->whereIn('requisition_id', $ids)->count();
    }

    public static function tooManyMessage(): string
    {
        return 'Print at most '.self::MAX_SELECTION.' requisitions at a time.';
    }

    public static function tooManyLinesMessage(int $lines): string
    {
        return "These requisitions have {$lines} lines; print at most ".self::MAX_LINES.' lines at a time. Deselect some and try again.';
    }
}

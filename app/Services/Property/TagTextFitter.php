<?php

namespace App\Services\Property;

/**
 * Chooses the font size and line breaks for a property tag value, so it fits
 * its white value box in dompdf (which can't shrink text to fit). It also owns
 * the sticker geometry: resources/views/pdf/partials/property-tag.blade.php
 * reads the constants and helpers below and does no math of its own.
 *
 * Geometry, in mm at the 90 × 55 reference size (all multiplied by scale):
 * the yellow BORDER_MM is drawn inside the tag box, so the tag keeps its
 * outer size. Inside it sit the HEADER_MM header (a HEADER_LOGO_MM logo
 * column and a text column of five lines) and then the seven rows. Both the
 * header and the rows table keep SIDE_MM on either side, and BOTTOM_MM sits
 * below the last row. Each row's pitch is rowHeightFor();
 * its white box is ROW_GAP_MM shorter (boxHeightFor()) and has BOX_PAD_MM
 * padding on the left and right.
 *
 * With the QR setting on, the tag keeps the whole slot and its scale, and a
 * white QR box sits inside it, right of the field rows: qrColumnWidthFor()
 * wide, its top qrBoxTopFor() below the top of the emerald box (the top of the
 * first white value box) and qrBoxHeightFor() high (down to the bottom of the
 * last one). The rows table narrows to rowsTableWidthFor(), leaving QR_GAP_MM
 * before the box. The label column keeps its width in mm, labelPercentFor(),
 * so only the value column narrows. Inside the box, within QR_PAD_MM on every
 * side: a label line, the square code (qrSizeFor()) and a number line, each
 * line qrTextWidthFor() wide and qrTextHeightFor() high.
 *
 *  - everything scales from a 90 × 55 mm reference tag;
 *  - one line may use up to 7.5 pt; two lines must both fit the box height,
 *    budgeting 1.4 em per rendered line; never below 3.8 pt;
 *  - character width is estimated at 0.62 em;
 *  - lines break at spaces where possible, otherwise hard-cut (serials and
 *    property numbers have no spaces);
 *  - text too long even at the minimum size is cut with "…" at the end of
 *    line two;
 *  - the returned size is floored to 0.01 pt (never rounded up), so it may
 *    sit up to 0.01 pt under MIN_PT × scale but never spills.
 *
 * Pure: no I/O.
 */
class TagTextFitter
{
    public const REFERENCE_WIDTH_MM = 90;

    public const REFERENCE_HEIGHT_MM = 55;

    public const MAX_PT = 7.5;

    public const MIN_PT = 3.8;

    public const RENDERED_LINE_EM = 1.4;

    public const CHAR_WIDTH_EM = 0.62;

    /** Width of the label column, as a percentage of the table. */
    public const LABEL_PERCENT = 32;

    public const ROW_COUNT = 7;

    public const PT_TO_MM = 0.3528;

    /** Yellow outer border on every side, drawn inside the tag box. */
    public const BORDER_MM = 1.5;

    /** Header block (logo and five text lines), inside the border. */
    public const HEADER_MM = 17;

    /** Logo column on the left of the header. */
    public const HEADER_LOGO_MM = 15;

    /**
     * Base font size of all five bold header lines. The size actually printed
     * is headerNameLines()' size_pt, which drops below this only when a long
     * entity name has to shrink.
     */
    public const HEADER_PT = 4.8;

    /** Side margin of the rows table, inside the border, on each side. */
    public const SIDE_MM = 1.5;

    /** Margin below the last row, inside the border. */
    public const BOTTOM_MM = 1.5;

    /** Vertical gap between the white value boxes. */
    public const ROW_GAP_MM = 0.6;

    /** Left and right padding inside each white value box. */
    public const BOX_PAD_MM = 0.8;

    /** Width of the white QR box. */
    public const QR_COLUMN_MM = 24;

    /** Gap between the narrowed rows table and the QR box. */
    public const QR_GAP_MM = 1.5;

    /** Padding inside the QR box; the code's quiet zone. */
    public const QR_PAD_MM = 1.5;

    /** Height kept for the label above the QR code and for the number below it. */
    public const QR_LINE_MM = 5;

    /** Font size of the label above the QR code. */
    public const QR_LABEL_PT = 4;

    /** The QR box never takes so much that the rows table gets less than this share. */
    private const QR_MIN_ROWS_SHARE = 0.6;

    private const STEP_PT = 0.25;

    public static function scaleFor(float $widthMm, float $heightMm): float
    {
        return min($widthMm / self::REFERENCE_WIDTH_MM, $heightMm / self::REFERENCE_HEIGHT_MM);
    }

    /**
     * Width of the rows table in mm: the tag inside the border, minus the side
     * margins.
     */
    public static function tableWidthFor(float $widthMm, float $scale): float
    {
        return $widthMm - 2 * self::BORDER_MM * $scale - 2 * self::SIDE_MM * $scale;
    }

    /**
     * Width of the QR box in mm.
     */
    public static function qrColumnWidthFor(float $widthMm, float $heightMm): float
    {
        return self::qrColumnWidth($widthMm, self::scaleFor($widthMm, $heightMm));
    }

    /**
     * Width of the rows table in mm: tableWidthFor(), less the QR box and its
     * gap when the tag carries one.
     */
    public static function rowsTableWidthFor(float $widthMm, float $heightMm, bool $qr): float
    {
        return self::rowsTableWidth($widthMm, self::scaleFor($widthMm, $heightMm), $qr);
    }

    /**
     * The label column as a percentage of the rows table: LABEL_PERCENT, or
     * with a QR box the larger share that keeps the labels' width in mm.
     */
    public static function labelPercentFor(float $widthMm, float $heightMm, bool $qr): float
    {
        if (! $qr) {
            return self::LABEL_PERCENT;
        }

        $scale = self::scaleFor($widthMm, $heightMm);

        return self::LABEL_PERCENT * self::tableWidthFor($widthMm, $scale) / self::rowsTableWidth($widthMm, $scale, true);
    }

    /**
     * Width a value's text may use in mm: the value column (the rows table
     * minus the label column) minus the white box's left and right padding.
     */
    public static function valueWidthFor(float $widthMm, float $scale, bool $qr = false): float
    {
        $valueColumn = self::tableWidthFor($widthMm, $scale) * (100 - self::LABEL_PERCENT) / 100;

        if ($qr) {
            $valueColumn -= self::tableWidthFor($widthMm, $scale) - self::rowsTableWidth($widthMm, $scale, true);
        }

        return max($valueColumn - 2 * self::BOX_PAD_MM * $scale, 10);
    }

    /**
     * Distance in mm from the top of the emerald box to the top of the QR box,
     * level with the first white value box.
     */
    public static function qrBoxTopFor(float $widthMm, float $heightMm): float
    {
        return (self::HEADER_MM + self::ROW_GAP_MM) * self::scaleFor($widthMm, $heightMm);
    }

    /**
     * Height of the QR box in mm: from the first white value box to the bottom
     * of the last.
     */
    public static function qrBoxHeightFor(float $widthMm, float $heightMm): float
    {
        $scale = self::scaleFor($widthMm, $heightMm);

        return self::ROW_COUNT * self::rowHeightFor($heightMm, $scale) - self::ROW_GAP_MM * $scale;
    }

    /**
     * Width in mm of the label and number lines: the QR box inside its padding.
     */
    public static function qrTextWidthFor(float $widthMm, float $heightMm): float
    {
        $scale = self::scaleFor($widthMm, $heightMm);

        return max(0.0, self::qrColumnWidth($widthMm, $scale) - 2 * self::QR_PAD_MM * $scale);
    }

    /**
     * Height in mm of the label line, and of the number line.
     */
    public static function qrTextHeightFor(float $widthMm, float $heightMm): float
    {
        return self::QR_LINE_MM * self::scaleFor($widthMm, $heightMm);
    }

    /**
     * Side of the square QR code in mm: what fits inside the box's padding,
     * between the label line and the number line.
     */
    public static function qrSizeFor(float $widthMm, float $heightMm): float
    {
        $height = self::qrBoxHeightFor($widthMm, $heightMm)
            - 2 * self::QR_PAD_MM * self::scaleFor($widthMm, $heightMm)
            - 2 * self::qrTextHeightFor($widthMm, $heightMm);

        return max(0.0, min(self::qrTextWidthFor($widthMm, $heightMm), $height));
    }

    /**
     * Pitch of one of the seven rows in mm: the tag inside the border, minus
     * the header and the bottom margin, split evenly. Includes the gap below
     * the white box; boxHeightFor() is the box itself.
     */
    public static function rowHeightFor(float $heightMm, float $scale): float
    {
        $rowsHeight = $heightMm - 2 * self::BORDER_MM * $scale - self::HEADER_MM * $scale - self::BOTTOM_MM * $scale;

        return $rowsHeight / self::ROW_COUNT;
    }

    /**
     * Height of a white value box in mm (the row pitch minus the row gap):
     * the height a value's lines must fit.
     */
    public static function boxHeightFor(float $heightMm, float $scale): float
    {
        return self::rowHeightFor($heightMm, $scale) - self::ROW_GAP_MM * $scale;
    }

    /**
     * Width of the header text column in mm. The header table sits inside the
     * side margins like the rows table, so the logo column and the text
     * column together make up tableWidthFor().
     */
    public static function headerTextWidthFor(float $widthMm, float $scale): float
    {
        return self::tableWidthFor($widthMm, $scale) - self::HEADER_LOGO_MM * $scale;
    }

    /**
     * fit() for a tag of the given size, deriving scale, value width and box
     * height exactly as the partial does. $qr narrows the value for a tag
     * carrying a QR box.
     *
     * @return array{size_pt: float, lines: list<string>}
     */
    public static function fitForTag(?string $text, float $widthMm, float $heightMm, bool $qr = false): array
    {
        $scale = self::scaleFor($widthMm, $heightMm);

        return self::fit($text, self::valueWidthFor($widthMm, $scale, $qr), $scale, self::boxHeightFor($heightMm, $scale));
    }

    /**
     * The entity name for header lines 4–5 and the single font size for the
     * whole header. All five header lines are bold and print at the returned
     * size_pt, so when a long name shrinks, the whole header shrinks with it
     * and stays uniform.
     *
     * The name takes at most two lines, at HEADER_PT × scale where possible.
     * A name too long for one line is split before its last " and " when both
     * halves fit at the base size. Otherwise it wraps greedily, shrinking by
     * STEP_PT down to MIN_PT × scale, and is cut with "…" if it still doesn't
     * fit. Sizes are floored.
     *
     * @return array{size_pt: float, lines: list<string>}
     */
    public static function headerNameLines(string $name, float $widthMm, float $heightMm): array
    {
        $scale = self::scaleFor($widthMm, $heightMm);
        $textWidth = self::headerTextWidthFor($widthMm, $scale);
        $basePt = self::HEADER_PT * $scale;
        $minPt = min(self::MIN_PT * $scale, $basePt);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '') {
            return ['size_pt' => self::floorPt($basePt), 'lines' => []];
        }

        $perLine = fn (float $size): int => max(4, (int) floor($textWidth / ($size * self::CHAR_WIDTH_EM * self::PT_TO_MM)));

        if (mb_strlen($name) <= $perLine($basePt)) {
            return ['size_pt' => self::floorPt($basePt), 'lines' => [$name]];
        }

        $and = mb_strrpos($name, ' and ');

        if ($and !== false && $and > 0) {
            $first = mb_substr($name, 0, $and);
            $second = mb_substr($name, $and + 1);

            if (mb_strlen($first) <= $perLine($basePt) && mb_strlen($second) <= $perLine($basePt)) {
                return ['size_pt' => self::floorPt($basePt), 'lines' => [$first, $second]];
            }
        }

        for ($size = $basePt; $size >= $minPt; $size -= self::STEP_PT) {
            $lines = self::wrap($name, $perLine($size));

            if (count($lines) <= 2) {
                return ['size_pt' => self::floorPt($size), 'lines' => $lines];
            }
        }

        $width = $perLine($minPt);
        $lines = self::wrap($name, $width);
        $second = implode(' ', array_slice($lines, 1));

        return ['size_pt' => self::floorPt($minPt), 'lines' => [$lines[0], mb_substr($second, 0, $width - 1).'…']];
    }

    /**
     * Font size (pt) and the value's lines: one or two, none for empty text.
     *
     * @return array{size_pt: float, lines: list<string>}
     */
    public static function fit(?string $text, float $valueWidthMm, float $scale, float $boxHeightMm): array
    {
        $maxPt = self::MAX_PT * $scale;
        $minPt = self::MIN_PT * $scale;
        $twoLineMaxPt = min($maxPt, $boxHeightMm / (2 * self::RENDERED_LINE_EM * self::PT_TO_MM));

        $text = trim((string) $text);

        if ($text === '') {
            return ['size_pt' => $maxPt, 'lines' => []];
        }

        $perLine = fn (float $size): int => max(4, (int) floor($valueWidthMm / ($size * self::CHAR_WIDTH_EM * self::PT_TO_MM)));

        for ($size = $maxPt; $size >= $minPt; $size -= self::STEP_PT) {
            if (mb_strlen($text) <= $perLine($size)) {
                return ['size_pt' => self::floorPt($size), 'lines' => [$text]];
            }
        }

        for ($size = max($twoLineMaxPt, $minPt); $size >= $minPt; $size -= self::STEP_PT) {
            $lines = self::wrap($text, $perLine($size));

            if (count($lines) <= 2) {
                return ['size_pt' => self::floorPt($size), 'lines' => $lines];
            }
        }

        $width = $perLine($minPt);
        $lines = self::wrap($text, $width);
        $second = implode(' ', array_slice($lines, 1));

        return ['size_pt' => self::floorPt($minPt), 'lines' => [$lines[0], mb_substr($second, 0, $width - 1).'…']];
    }

    /**
     * Round a fitted size down to 0.01 pt, never up: a size rounded up could
     * overflow the row height or the line's character capacity. Rounded to 6
     * places first so float noise (3.8 × 100 = 379.99…) doesn't drop a step.
     */
    public static function floorPt(float $size): float
    {
        return floor(round($size * 100, 6)) / 100;
    }

    private static function qrColumnWidth(float $widthMm, float $scale): float
    {
        $room = self::tableWidthFor($widthMm, $scale) * (1 - self::QR_MIN_ROWS_SHARE) - self::QR_GAP_MM * $scale;

        return max(0.0, min(self::QR_COLUMN_MM * $scale, $room));
    }

    private static function rowsTableWidth(float $widthMm, float $scale, bool $qr): float
    {
        $table = self::tableWidthFor($widthMm, $scale);

        return $qr ? $table - self::qrColumnWidth($widthMm, $scale) - self::QR_GAP_MM * $scale : $table;
    }

    /**
     * Break text into lines of at most $width characters: at spaces where
     * possible, otherwise hard-cut.
     *
     * @return list<string>
     */
    public static function wrap(string $text, int $width): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            while (mb_strlen($word) > $width) {
                $room = $line === '' ? $width : $width - mb_strlen($line) - 1;

                if ($room < 4) {
                    $lines[] = $line;
                    $line = '';
                    $room = $width;
                }

                $lines[] = ($line === '' ? '' : $line.' ').mb_substr($word, 0, $room);
                $word = mb_substr($word, $room);
                $line = '';
            }

            if ($line === '') {
                $line = $word;
            } elseif (mb_strlen($line) + 1 + mb_strlen($word) <= $width) {
                $line .= ' '.$word;
            } else {
                $lines[] = $line;
                $line = $word;
            }
        }

        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }
}

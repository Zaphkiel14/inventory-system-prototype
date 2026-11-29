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
     * Width a value's text may use in mm: the value column (the table minus
     * the label column) minus the white box's left and right padding.
     */
    public static function valueWidthFor(float $widthMm, float $scale): float
    {
        $valueColumn = self::tableWidthFor($widthMm, $scale) * (100 - self::LABEL_PERCENT) / 100;

        return max($valueColumn - 2 * self::BOX_PAD_MM * $scale, 10);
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
     * height exactly as the partial does.
     *
     * @return array{size_pt: float, lines: list<string>}
     */
    public static function fitForTag(?string $text, float $widthMm, float $heightMm): array
    {
        $scale = self::scaleFor($widthMm, $heightMm);

        return self::fit($text, self::valueWidthFor($widthMm, $scale), $scale, self::boxHeightFor($heightMm, $scale));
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

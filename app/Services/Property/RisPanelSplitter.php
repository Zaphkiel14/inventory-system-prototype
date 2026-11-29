<?php

namespace App\Services\Property;

use App\Enums\PaperSize;

/**
 * Splits RIS lines into fixed-height half-sheet panels. Two panels share one
 * landscape sheet, and every panel repeats the full header and footer, so
 * only the item area (whose height comes from the sheet height) is filled.
 *
 * Heights are estimated in points from the rendered metrics of
 * pdf/ris.blade.php: a one-line row is 15pt and each further text line in the
 * row (wrapped stock no., description, brand/model/serial sub-line or
 * remarks) adds 9pt. Characters per line follow from the panel's width.
 * A line is never split; a line taller than a whole panel goes on a panel of
 * its own.
 *
 * The space left under a panel's lines is filled with `blank_rows` ruled
 * one-line rows. The last panel always gets at least one, whose Description
 * cell carries "NOTHING FOLLOWS": when its lines leave no room for a row, its
 * final line moves to a new panel (unless that line is alone, when it already
 * overflows and gets the row anyway). `filler_pt` is what is left under the
 * last whole row (never negative), for the view to add to that row.
 *
 * @phpstan-type RisLine array{stock_no: string, unit: string, description: string, quantity: int, stock_available: string, issue_qty: int, remarks: ?string, units: array<int, array{brand: ?string, model: ?string, serial_number: ?string}>}
 * @phpstan-type RisPanel array{number: int, count: int, is_last: bool, lines: list<RisLine>, blank_rows: int, filler_pt: int}
 */
class RisPanelSplitter
{
    /**
     * Points of the panel's height outside the item area: the page margins, letterhead,
     * Fund Cluster, Division/Office rows, column headings, Purpose, the spacer row, signatures and the page
     * label. NOTHING FOLLOWS sits inside the item area, in the last panel's first blank row.
     */
    public const int RESERVED_HEIGHT_PT = 358;

    /** Height of a row whose cells all fit on one text line. */
    public const int ROW_HEIGHT_PT = 15;

    /** Height each further text line adds to a row. */
    public const int EXTRA_LINE_HEIGHT_PT = 9;

    /** Horizontal points of a landscape sheet not given to the two panels: page margins and the gutter. */
    public const int SHEET_HORIZONTAL_SPACE_PT = 58;

    /** Horizontal padding inside a table cell. */
    public const int CELL_PADDING_PT = 5;

    /** Column widths as a share of the panel width, as in pdf/ris.blade.php. */
    public const float STOCK_NO_COLUMN_SHARE = 0.10;

    public const float DESCRIPTION_COLUMN_SHARE = 0.37;

    public const float REMARKS_COLUMN_SHARE = 0.20;

    /**
     * Average glyph width in points per text kind. Measured in dompdf and rounded up
     * (so the character counts round down), because dompdf does not clip an overfull
     * panel: overflowing rows push the whole sheet apart.
     */
    public const float DESCRIPTION_CHAR_WIDTH_PT = 5.1;

    public const float UNIT_CHAR_WIDTH_PT = 3.3;

    public const float REMARKS_CHAR_WIDTH_PT = 4.3;

    public const float STOCK_NO_CHAR_WIDTH_PT = 3.8;

    /**
     * Packs the lines in order into as few panels as the item-area height allows,
     * then counts each panel's blank rows (whole ROW_HEIGHT_PT rows of the
     * space left: floor((item area - used) / row height)).
     *
     * @param  array<int, RisLine>  $lines
     * @return non-empty-list<RisPanel>
     */
    public static function split(array $lines, PaperSize $paperSize): array
    {
        $budget = self::itemAreaHeight($paperSize);
        $panelWidth = self::panelWidth($paperSize);

        /** @var non-empty-list<list<RisLine>> $groups */
        $groups = [[]];
        /** @var non-empty-list<int> $heights */
        $heights = [0];

        foreach ($lines as $line) {
            $height = self::lineHeight($line, $panelWidth);
            $current = array_key_last($groups);

            if ($groups[$current] !== [] && $budget < $heights[$current] + $height) {
                $groups[] = [];
                $heights[] = 0;
                $current++;
            }

            $groups[$current][] = $line;
            $heights[$current] += $height;
        }

        $last = array_key_last($groups);

        if (count($groups[$last]) > 1 && $budget - $heights[$last] < self::ROW_HEIGHT_PT) {
            $moved = array_pop($groups[$last]);
            $movedHeight = self::lineHeight($moved, $panelWidth);
            $heights[$last] -= $movedHeight;
            $groups[] = [$moved];
            $heights[] = $movedHeight;
        }

        $count = count($groups);
        $panels = [];

        foreach ($groups as $index => $group) {
            $isLast = $index === $count - 1;
            $blankRows = max(0, intdiv($budget - $heights[$index], self::ROW_HEIGHT_PT));
            $blankRows = $isLast ? max(1, $blankRows) : $blankRows;

            $panels[] = [
                'number' => $index + 1,
                'count' => $count,
                'is_last' => $isLast,
                'lines' => $group,
                'blank_rows' => $blankRows,
                'filler_pt' => max(0, $budget - $heights[$index] - $blankRows * self::ROW_HEIGHT_PT),
            ];
        }

        return $panels;
    }

    /**
     * Points available for item rows in one panel: the landscape sheet's height
     * (its short side) less the reserved header and footer.
     */
    public static function itemAreaHeight(PaperSize $paperSize): int
    {
        $sheetHeight = match ($paperSize) {
            PaperSize::A4 => 595,
            PaperSize::Letter, PaperSize::Legal => 612,
        };

        return $sheetHeight - self::RESERVED_HEIGHT_PT;
    }

    /**
     * Points of width one panel gets: half of the landscape sheet's width (its
     * long side) after the margins and gutter.
     */
    public static function panelWidth(PaperSize $paperSize): float
    {
        $sheetWidth = match ($paperSize) {
            PaperSize::A4 => 842,
            PaperSize::Letter => 792,
            PaperSize::Legal => 1008,
        };

        return ($sheetWidth - self::SHEET_HORIZONTAL_SPACE_PT) / 2;
    }

    /**
     * Characters that fit on one line of a column, rounded down; at least one.
     */
    public static function charsPerLine(float $panelWidth, float $columnShare, float $charWidth): int
    {
        return max(1, (int) floor(($panelWidth * $columnShare - self::CELL_PADDING_PT) / $charWidth));
    }

    /**
     * Estimated rendered height of one line's row, in points, for a panel of the
     * given width. The row is as tall as its tallest cell: Stock No., Description
     * (with its brand/model/serial sub-lines) or Remarks.
     *
     * @param  RisLine  $line
     */
    public static function lineHeight(array $line, float $panelWidth): int
    {
        $descriptionLines = self::wrappedLineCount(
            $line['description'],
            self::charsPerLine($panelWidth, self::DESCRIPTION_COLUMN_SHARE, self::DESCRIPTION_CHAR_WIDTH_PT),
        );
        $unitChars = self::charsPerLine($panelWidth, self::DESCRIPTION_COLUMN_SHARE, self::UNIT_CHAR_WIDTH_PT);

        foreach ($line['units'] as $unit) {
            $text = self::unitText($unit);

            if ($text !== '') {
                $descriptionLines += self::wrappedLineCount($text, $unitChars);
            }
        }

        $textLines = max(
            $descriptionLines,
            self::wrappedLineCount((string) $line['remarks'], self::charsPerLine($panelWidth, self::REMARKS_COLUMN_SHARE, self::REMARKS_CHAR_WIDTH_PT)),
            self::wrappedLineCount($line['stock_no'], self::charsPerLine($panelWidth, self::STOCK_NO_COLUMN_SHARE, self::STOCK_NO_CHAR_WIDTH_PT)),
        );

        return self::ROW_HEIGHT_PT + self::EXTRA_LINE_HEIGHT_PT * ($textLines - 1);
    }

    /**
     * The sub-line the view prints for an issued unit; empty when it has no content.
     *
     * @param  array{brand: ?string, model: ?string, serial_number: ?string}  $unit
     */
    private static function unitText(array $unit): string
    {
        $parts = array_filter([
            filled($unit['brand']) ? 'Brand: '.$unit['brand'] : null,
            filled($unit['model']) ? 'Model: '.$unit['model'] : null,
            filled($unit['serial_number']) ? 'Serial: '.$unit['serial_number'] : null,
        ]);

        return implode('  /  ', $parts);
    }

    /**
     * Lines a word-wrapped text takes at the given width; at least one.
     */
    private static function wrappedLineCount(string $text, int $charsPerLine): int
    {
        $text = trim($text);

        if ($text === '') {
            return 1;
        }

        return substr_count(wordwrap($text, $charsPerLine, "\n", true), "\n") + 1;
    }
}

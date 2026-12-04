<?php

namespace App\Services\Property;

use App\Enums\PaperSize;

/**
 * Splits RIS lines into fixed-height half-sheet panels. Two panels share one
 * landscape sheet, and every panel repeats the full header and footer, so
 * only the item area (whose height comes from the sheet height) is filled.
 *
 * Heights are estimated in points from the rendered metrics of
 * pdf/partials/ris-panel.blade.php and ris-styles.blade.php: a one-line row is 15pt and each further text line in the
 * row (wrapped stock no., description, brand/model/serial sub-line or
 * remarks) adds 9pt. Characters per line follow from the panel's width.
 *
 * A line that fits a panel is never split. One too tall for a panel (for the
 * document's final line: with no room left under it for NOTHING FOLLOWS) is
 * split between its issued units, so none is cut off. The first row keeps the
 * whole line and as many units as fit, starting on the current panel if at
 * least one does; each following panel opens with a continuation row holding
 * the next units, flagged `continued`, with no quantities, Stock Available or
 * remarks, so nothing is counted twice. Without two units to split between, a
 * too-tall line goes on a panel of its own.
 *
 * The space left under a panel's lines is filled with `blank_rows` ruled
 * one-line rows. The last panel always gets at least one, whose Description
 * cell carries "NOTHING FOLLOWS": when its lines leave no room for a row, its
 * final line moves to a new panel (unless that line is alone, when it already
 * overflows and gets the row anyway). `filler_pt` is what is left under the
 * last whole row (never negative), for the view to add to that row.
 *
 * The header and footer repeat on every panel, so their height is one number
 * per document: RESERVED_HEIGHT_PT when every variable field fits on one line,
 * plus frameExtraHeight() for the lines those fields wrap onto (entity name,
 * Division/RC Code and Office/RIS No. rows, Purpose, and the Printed Name and
 * Designation rows of the signatures, each row as tall as its tallest cell).
 * itemAreaHeight() takes both and SAFETY_MARGIN_PT off the sheet height.
 *
 * @phpstan-type RisLine array{stock_no: string, unit: string, description: string, quantity: ?int, stock_available: string, issue_qty: ?int, remarks: ?string, units: array<int, array{brand: ?string, model: ?string, serial_number: ?string}>, continued?: bool}
 * @phpstan-type RisPanel array{number: int, count: int, is_last: bool, lines: list<RisLine>, blank_rows: int, filler_pt: int}
 * @phpstan-type RisSignatory array{name: ?string, designation: ?string}
 * @phpstan-type RisFrame array{entity_name: string, division: ?string, rc_code: ?string, office: ?string, ris_number: ?string, purpose: string, signatories: list<RisSignatory>}
 */
class RisPanelSplitter
{
    /** Top and bottom page margins (18pt each). */
    public const float PAGE_MARGINS_PT = 36.0;

    /**
     * Height of table.ris-top (title and logos/entity row, Fund Cluster row) with the
     * default entity name on its 3 lines: 102.31pt measured on A4 and Letter, rounded up.
     * At 1-2 entity lines the logos set it (89.77pt), so a shorter name gives nothing back.
     */
    public const float LETTERHEAD_HEIGHT_PT = 102.4;

    /**
     * Everything else outside the item area when its text fits on one line, the same on
     * A4 and Letter: Appendix line 12.5, Division/Office rows 2 × 14.5, column headings,
     * Purpose 21.4, spacer 2, signatures 84.0 and the page label 12.0.
     */
    public const float FRAME_BODY_HEIGHT_PT = 193.4;

    /**
     * Points of the panel's height outside the item area when every variable field is
     * at its baseline line count. NOTHING FOLLOWS sits inside the item area, in the last
     * panel's first blank row.
     */
    public const float RESERVED_HEIGHT_PT = self::PAGE_MARGINS_PT + self::LETTERHEAD_HEIGHT_PT + self::FRAME_BODY_HEIGHT_PT;

    /** Points kept free under the header and footer estimate, for estimation error. */
    public const float SAFETY_MARGIN_PT = 4.0;

    /**
     * Glyph widths of DejaVu Sans at 7pt from dompdf's font metrics, rounded up:
     * [lowercase/other, uppercase, space]. Other sizes scale linearly.
     *
     * @var array{normal: array{float, float, float}, bold: array{float, float, float}}
     */
    public const array GLYPH_WIDTHS_7PT = [
        'normal' => [4.0, 4.8, 2.3],
        'bold' => [4.5, 5.3, 2.5],
    ];

    /**
     * How each wrapping header/footer field is measured, from dompdf renders on A4 and
     * Letter. The text width is `width_slope` × panel width + `width_offset_pt` (the
     * cell's content width; fitted to both papers), less `label_pt` (an inline label
     * such as "Division: " plus the fill span's padding). The field's extra height for
     * `n` lines is max(min_pt, line_pt × n) − max(min_pt, line_pt × base_lines), where
     * base_lines is the line count RESERVED_HEIGHT_PT already includes.
     *
     * @var array<string, array{width_slope: float, width_offset_pt: float, label_pt: float, font_pt: float, weight: 'normal'|'bold', uppercase: bool, base_lines: int, line_pt: float, min_pt: float}>
     */
    public const array FRAME_FIELDS = [
        // At 1-3 lines the logos and the baseline letterhead set the row height; each line from the 4th adds 15.37pt.
        'entity_name' => ['width_slope' => 0.856, 'width_offset_pt' => -111.4, 'label_pt' => 0.0, 'font_pt' => 10.0, 'weight' => 'bold', 'uppercase' => true, 'base_lines' => 3, 'line_pt' => 15.4, 'min_pt' => 0.0],
        'division' => ['width_slope' => 0.536, 'width_offset_pt' => -4.9, 'label_pt' => 38.33, 'font_pt' => 7.0, 'weight' => 'normal', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 10.76, 'min_pt' => 0.0],
        'office' => ['width_slope' => 0.536, 'width_offset_pt' => -4.9, 'label_pt' => 31.12, 'font_pt' => 7.0, 'weight' => 'normal', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 10.76, 'min_pt' => 0.0],
        'rc_code' => ['width_slope' => 0.456, 'width_offset_pt' => -4.85, 'label_pt' => 105.26, 'font_pt' => 7.0, 'weight' => 'normal', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 10.76, 'min_pt' => 0.0],
        'ris_number' => ['width_slope' => 0.456, 'width_offset_pt' => -4.85, 'label_pt' => 35.93, 'font_pt' => 7.0, 'weight' => 'normal', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 10.76, 'min_pt' => 0.0],
        // The 18pt minimum holds one line: 21.4 / 24.9 / 35.6pt for 1 / 2 / 3 lines.
        'purpose' => ['width_slope' => 1.0, 'width_offset_pt' => -6.8, 'label_pt' => 32.8, 'font_pt' => 7.0, 'weight' => 'normal', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 10.76, 'min_pt' => 18.0],
        'signatory_name' => ['width_slope' => 0.216, 'width_offset_pt' => -6.6, 'label_pt' => 0.0, 'font_pt' => 7.0, 'weight' => 'bold', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 9.0, 'min_pt' => 0.0],
        'signatory_designation' => ['width_slope' => 0.216, 'width_offset_pt' => -6.6, 'label_pt' => 0.0, 'font_pt' => 7.0, 'weight' => 'normal', 'uppercase' => false, 'base_lines' => 1, 'line_pt' => 9.0, 'min_pt' => 0.0],
    ];

    /** Height of a row whose cells all fit on one text line. */
    public const int ROW_HEIGHT_PT = 15;

    /** Height each further text line adds to a row. */
    public const int EXTRA_LINE_HEIGHT_PT = 9;

    /** Horizontal points of a landscape sheet not given to the two panels: page margins and the gutter. */
    public const int SHEET_HORIZONTAL_SPACE_PT = 58;

    /** What the view prints after a continuation row's description. */
    public const string CONTINUED_SUFFIX = ' (continued)';

    /** Horizontal padding inside a table cell. */
    public const int CELL_PADDING_PT = 5;

    /** Column widths as a share of the panel width, as in pdf/partials/ris-panel.blade.php. */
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
     * space left: floor((item area - used) / row height)). `$itemAreaPt` is
     * itemAreaHeight() for the document. A line too tall for it is split
     * between its units (see the class comment).
     *
     * @param  array<int, RisLine>  $lines
     * @return non-empty-list<RisPanel>
     */
    public static function split(array $lines, PaperSize $paperSize, int $itemAreaPt): array
    {
        $budget = max(0, $itemAreaPt);
        $panelWidth = self::panelWidth($paperSize);

        /** @var non-empty-list<list<RisLine>> $groups */
        $groups = [[]];
        /** @var non-empty-list<int> $heights */
        $heights = [0];

        $newPanel = function () use (&$groups, &$heights): void {
            $groups[] = [];
            $heights[] = 0;
        };

        $place = function (array $row, int $rowHeight) use (&$groups, &$heights): void {
            $current = array_key_last($groups);
            $groups[$current][] = $row;
            $heights[$current] += $rowHeight;
        };

        $finalKey = array_key_last($lines);

        foreach ($lines as $key => $line) {
            $height = self::lineHeight($line, $panelWidth);
            $current = array_key_last($groups);
            // The final line must also leave a row for NOTHING FOLLOWS.
            $reserved = $key === $finalKey ? self::ROW_HEIGHT_PT : 0;
            $units = array_values($line['units']);

            if (count($units) < 2 || $height <= $budget - $reserved) {
                if ($groups[$current] !== [] && $budget < $heights[$current] + $height) {
                    $newPanel();
                }

                $place($line, $height);

                continue;
            }

            $space = $budget - $heights[$current];
            $row = [...$line, 'units' => [array_shift($units)]];

            if ($groups[$current] !== [] && self::lineHeight($row, $panelWidth) > $space) {
                $newPanel();
                $space = $budget;
            }

            foreach ($units as $unit) {
                $longer = [...$row, 'units' => [...$row['units'], $unit]];

                if (self::lineHeight($longer, $panelWidth) <= $space) {
                    $row = $longer;

                    continue;
                }

                $place($row, self::lineHeight($row, $panelWidth));
                $newPanel();
                $space = $budget;
                $row = self::continuationRow($line, [$unit]);
            }

            $tail = [];

            while (count($row['units']) > 1 && self::lineHeight($row, $panelWidth) > $space - $reserved) {
                array_unshift($tail, array_pop($row['units']));
            }

            $place($row, self::lineHeight($row, $panelWidth));

            if ($tail !== []) {
                $newPanel();
                $rest = self::continuationRow($line, $tail);
                $place($rest, self::lineHeight($rest, $panelWidth));
            }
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
     * The rest of a split line: the same item, the next units, and nothing that
     * would count the line a second time.
     *
     * @param  RisLine  $line
     * @param  list<array{brand: ?string, model: ?string, serial_number: ?string}>  $units
     * @return RisLine
     */
    private static function continuationRow(array $line, array $units): array
    {
        return [
            ...$line,
            'quantity' => null,
            'stock_available' => '',
            'issue_qty' => null,
            'remarks' => null,
            'units' => $units,
            'continued' => true,
        ];
    }

    /**
     * Points available for item rows in one panel: the landscape sheet's height
     * (its short side) less the one-line header and footer, the safety margin and
     * `$frameExtraPt` (frameExtraHeight() for the document), rounded down. Never negative.
     */
    public static function itemAreaHeight(PaperSize $paperSize, float $frameExtraPt = 0.0): int
    {
        $sheetHeight = match ($paperSize) {
            PaperSize::A4 => 595.28,
            PaperSize::Letter, PaperSize::Legal => 612.0,
        };

        return max(0, (int) floor($sheetHeight - self::RESERVED_HEIGHT_PT - self::SAFETY_MARGIN_PT - max(0.0, $frameExtraPt)));
    }

    /**
     * Points the header and footer grow beyond RESERVED_HEIGHT_PT because their text
     * wraps past its baseline line count. The Division row is as tall as the taller of
     * Division and RC Code, the Office row of Office and RIS No., and the Printed Name
     * and Designation rows each of their tallest of the four signatories.
     *
     * @param  RisFrame  $frame
     */
    public static function frameExtraHeight(array $frame, PaperSize $paperSize): float
    {
        $panelWidth = self::panelWidth($paperSize);
        $signatories = $frame['signatories'];

        return self::fieldExtraHeight('entity_name', [$frame['entity_name']], $panelWidth)
            + max(
                self::fieldExtraHeight('division', [(string) $frame['division']], $panelWidth),
                self::fieldExtraHeight('rc_code', [(string) $frame['rc_code']], $panelWidth),
            )
            + max(
                self::fieldExtraHeight('office', [(string) $frame['office']], $panelWidth),
                self::fieldExtraHeight('ris_number', [(string) $frame['ris_number']], $panelWidth),
            )
            + self::fieldExtraHeight('purpose', [$frame['purpose']], $panelWidth)
            + self::fieldExtraHeight('signatory_name', array_map(fn (array $person): string => (string) $person['name'], $signatories), $panelWidth)
            + self::fieldExtraHeight('signatory_designation', array_map(fn (array $person): string => (string) $person['designation'], $signatories), $panelWidth);
    }

    /**
     * Lines a field's text takes in its cell on a panel of the given width: the most
     * of the given texts (one per cell of the row).
     *
     * @param  key-of<self::FRAME_FIELDS>  $field
     * @param  array<int, string>  $texts
     */
    public static function fieldLineCount(string $field, array $texts, float $panelWidth): int
    {
        $spec = self::FRAME_FIELDS[$field];
        $width = $panelWidth * $spec['width_slope'] + $spec['width_offset_pt'] - $spec['label_pt'];

        return max([1, ...array_map(
            fn (string $text): int => self::fittedLineCount($spec['uppercase'] ? mb_strtoupper($text) : $text, $width, $spec['font_pt'], $spec['weight']),
            $texts,
        )]);
    }

    /**
     * Points one header/footer row grows beyond its baseline height.
     *
     * @param  key-of<self::FRAME_FIELDS>  $field
     * @param  array<int, string>  $texts
     */
    private static function fieldExtraHeight(string $field, array $texts, float $panelWidth): float
    {
        $spec = self::FRAME_FIELDS[$field];
        $lines = self::fieldLineCount($field, $texts, $panelWidth);
        $height = fn (int $lineCount): float => max($spec['min_pt'], $spec['line_pt'] * $lineCount);

        return max(0.0, $height($lines) - $height($spec['base_lines']));
    }

    /**
     * Lines a text takes when its words are fitted greedily into the width, as dompdf
     * wraps them (whole words; a word wider than a line counts the lines it would fill).
     * Widths come from GLYPH_WIDTHS_7PT scaled to the font size; at least one line.
     *
     * @param  'normal'|'bold'  $weight
     */
    private static function fittedLineCount(string $text, float $width, float $fontPt, string $weight): int
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === [] || $width <= 0) {
            return 1;
        }

        [$lowerWidth, $upperWidth, $spaceWidth] = array_map(fn (float $glyph): float => $glyph * $fontPt / 7, self::GLYPH_WIDTHS_7PT[$weight]);
        $lines = 1;
        $used = 0.0;

        foreach ($words as $word) {
            $wordWidth = 0.0;

            foreach (mb_str_split($word) as $glyph) {
                $wordWidth += mb_strtoupper($glyph) === $glyph && mb_strtolower($glyph) !== $glyph ? $upperWidth : $lowerWidth;
            }

            if ($used > 0 && $used + $spaceWidth + $wordWidth <= $width) {
                $used += $spaceWidth + $wordWidth;

                continue;
            }

            if ($used > 0) {
                $lines++;
            }

            $wordLines = max(1, (int) ceil($wordWidth / $width));
            $lines += $wordLines - 1;
            $used = $wordWidth - ($wordLines - 1) * $width;
        }

        return $lines;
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
            $line['description'].(($line['continued'] ?? false) ? self::CONTINUED_SUFFIX : ''),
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

<?php

namespace App\Services\Exports;

use App\Enums\StockStatus;
use App\Support\PropertySettings;
use Carbon\CarbonImmutable;
use Closure;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalColorScale;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalFormatValueObject;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Writes table workbooks with PhpSpreadsheet. Every sheet has the entity header
 * (rows 1-3), a styled table header in row 5 with an autofilter, real number,
 * currency, percent and date cells, and optionally a totals row.
 *
 * All text goes in as explicit string cells (never through setCellValue() or
 * fromArray(), whose value binder turns text starting with "=" into a formula),
 * so item or supplier names can never run as formulas. The only formulas in a
 * workbook are the SUM()s of the totals rows.
 *
 * @phpstan-type Column array{header: string, format: non-empty-string, align?: non-empty-string, maxWidth?: int}
 * @phpstan-type SheetTable array{columns: non-empty-list<Column>, rows: list<list<mixed>>, formats?: list<array<int, non-empty-string>>, totals?: non-empty-list<int<1, max>>, statusColumn?: int<0, max>, scaleColumn?: int<0, max>}
 * @phpstan-type SheetPlan array{name: string, reportType: string, subtitle: string, table: SheetTable, landscape?: bool}
 */
class TableWorkbook
{
    public const CURRENCY = '"₱"#,##0.00;[Red]-"₱"#,##0.00';

    public const INTEGER = '#,##0;[Red]-#,##0';

    public const SIGNED_INTEGER = '+#,##0;[Red]-#,##0;0';

    public const DECIMAL = '#,##0.00';

    public const DATE = 'mmm d, yyyy';

    public const DATETIME = 'mmm d, yyyy h:mm AM/PM';

    public const PERCENT = '0.0%;[Red]-0.0%';

    public const TEXT = '@';

    /** The table header row; rows 1-3 are the title block and row 4 is empty. */
    public const HEADER_ROW = 5;

    public const ROW_HEIGHT = 20;

    private const MIN_WIDTH = 10;

    private const MAX_WIDTH = 45;

    /** The most characters Excel keeps in one cell. */
    private const MAX_CELL_LENGTH = 32767;

    /** The title block is merged at least this wide (column width units, about a portrait page). */
    private const TITLE_WIDTH = 90;

    /** @var array<string, string> Readable text shades of the StockStatus colours. */
    private const STATUS_COLOURS = [
        'red' => 'DC2626',
        'orange' => 'EA580C',
        'amber' => 'B45309',
        'green' => '059669',
        'rose' => 'E11D48',
    ];

    /**
     * @param  Closure(): string  $build  writes the workbook and returns its temporary path
     */
    public function download(Closure $build, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($build): void {
            $path = $build();

            try {
                readfile($path);
            } finally {
                @unlink($path);
            }
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Write the workbook to a temporary file and return its path.
     *
     * @param  array{title: string, subject: string, creator: string}  $properties
     * @param  list<SheetPlan>  $sheets
     * @param  (Closure(Worksheet, int): void)|null  $decorate  runs on each sheet after its table is written
     */
    public function build(array $properties, array $sheets, ?Closure $decorate = null): string
    {
        $entity = PropertySettings::entityName();

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $spreadsheet->getProperties()
            ->setTitle($this->clean($properties['title']))
            ->setSubject($this->clean($properties['subject']))
            ->setCompany($this->clean((string) config('app.name')))
            ->setCreator($this->clean($properties['creator']))
            ->setLastModifiedBy($this->clean($properties['creator']));

        $path = (string) tempnam(sys_get_temp_dir(), 'report-');

        try {
            foreach ($sheets as $sheetIndex => $plan) {
                $sheet = $sheetIndex === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
                $sheet->setTitle($plan['name']);

                $widths = $this->columnWidths($plan);

                $this->setUpSheet($sheet, $widths, $plan['landscape'] ?? count($widths) > 6);
                $this->writeRows($sheet, $entity, $plan, $widths);

                if ($decorate !== null) {
                    $decorate($sheet, $sheetIndex);
                }
            }

            $spreadsheet->setActiveSheetIndex(0);

            $writer = new Xlsx($spreadsheet);
            // The totals are the only formulas; calculating them stores their values.
            $writer->setPreCalculateFormulas(true);
            $writer->setIncludeCharts(true);
            $writer->save($path);
        } catch (\Throwable $exception) {
            @unlink($path);

            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return $path;
    }

    /* ------------------------------------------------------------------ */
    /* Sheets and cells */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<int<0, max>, float>  $widths
     */
    private function setUpSheet(Worksheet $sheet, array $widths, bool $landscape): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(self::ROW_HEIGHT);

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        $sheet->getPageSetup()
            ->setOrientation($landscape ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setHorizontalCentered(true)
            ->setRowsToRepeatAtTopByStartAndEnd(self::HEADER_ROW, self::HEADER_ROW);

        $sheet->getPageMargins()->setTop(0.6)->setBottom(0.6)->setLeft(0.4)->setRight(0.4)->setHeader(0.3)->setFooter(0.3);

        $sheet->getHeaderFooter()->setOddFooter('&L&A&RPage &P of &N');
    }

    /**
     * @param  SheetPlan  $plan
     * @param  array<int<0, max>, float>  $widths
     */
    private function writeRows(Worksheet $sheet, string $entity, array $plan, array $widths): void
    {
        $columns = $plan['table']['columns'];
        $rows = $plan['table']['rows'];
        $formats = $plan['table']['formats'] ?? [];
        $statusColumn = $plan['table']['statusColumn'] ?? null;
        // Narrow tables borrow empty columns, which keep Excel's default width of about 9.
        $titleColumns = max(count($columns), 4);
        $titleWidth = array_sum($widths) + 9 * ($titleColumns - count($columns));

        while ($titleWidth < self::TITLE_WIDTH) {
            $titleColumns++;
            $titleWidth += 9;
        }

        $lastTitleColumn = Coordinate::stringFromColumnIndex($titleColumns);

        // Text, width of a character in column units, line height, padding, font.
        $titles = [
            1 => [$entity, 1.4, 20, 6, ['bold' => true, 'size' => 14, 'color' => ['rgb' => '111827']]],
            2 => [$plan['reportType'], 1.2, 17, 5, ['bold' => true, 'size' => 12, 'color' => ['rgb' => '374151']]],
            3 => [$plan['subtitle'], 0.95, 14, 6, ['size' => 10, 'color' => ['rgb' => '6B7280']]],
        ];

        foreach ($titles as $row => [$title, $characterWidth, $lineHeight, $padding, $font]) {
            $lines = max(1, (int) ceil(mb_strlen($title) * $characterWidth / $titleWidth));

            $this->text($sheet, 'A'.$row, $title);
            $sheet->mergeCells("A{$row}:{$lastTitleColumn}{$row}");
            $sheet->getRowDimension($row)->setRowHeight(min(409, $lineHeight * $lines + $padding));
            $sheet->getStyle('A'.$row)->applyFromArray([
                'font' => $font,
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
        }

        $sheet->getRowDimension(4)->setRowHeight(10);
        $sheet->getRowDimension(self::HEADER_ROW)->setRowHeight(28);

        $alignments = [];
        $wraps = [];

        foreach ($columns as $index => $column) {
            $alignments[$index] = $column['align'] ?? ($this->isNumeric($column['format'], $formats, $index) ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT);
            $wraps[$index] = false;

            foreach ($rows as $rowIndex => $values) {
                $text = (string) ($values[$index] ?? '');

                if (($formats[$rowIndex][$index] ?? $column['format']) === self::TEXT && (str_contains($text, "\n") || mb_strlen($text) > $widths[$index] - 2)) {
                    $wraps[$index] = true;

                    break;
                }
            }

            $coordinate = Coordinate::stringFromColumnIndex($index + 1).self::HEADER_ROW;

            $this->text($sheet, $coordinate, $column['header']);
            $sheet->getStyle($coordinate)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '111827']],
                'alignment' => ['horizontal' => $alignments[$index], 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '9CA3AF']]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
            ]);
        }

        if ($rows !== []) {
            $this->writeData($sheet, $columns, $rows, $formats, $widths, $alignments, $wraps, $statusColumn);
        }

        if ($rows !== []) {
            $lastRow = self::HEADER_ROW + count($rows);

            $sheet->setAutoFilter('A'.self::HEADER_ROW.':'.Coordinate::stringFromColumnIndex(count($columns)).$lastRow);

            if (isset($plan['table']['totals'])) {
                $this->writeTotals($sheet, $columns, $plan['table']['totals'], $alignments, $lastRow);
            }

            if (isset($plan['table']['scaleColumn'])) {
                $this->addColourScale($sheet, Coordinate::stringFromColumnIndex($plan['table']['scaleColumn'] + 1), $lastRow);
            }
        }

        $sheet->freezePane('A'.(self::HEADER_ROW + 1));
        $sheet->setSelectedCells('A'.(self::HEADER_ROW + 1));
    }

    /**
     * The data rows. Styles are applied to whole column and row ranges; only a
     * cell with its own format or a status colour is styled by itself.
     *
     * @param  non-empty-list<Column>  $columns
     * @param  non-empty-list<list<mixed>>  $rows
     * @param  array<int, array<int, non-empty-string>>  $formats
     * @param  array<int<0, max>, float>  $widths
     * @param  array<int, string>  $alignments
     * @param  array<int, bool>  $wraps
     */
    private function writeData(Worksheet $sheet, array $columns, array $rows, array $formats, array $widths, array $alignments, array $wraps, ?int $statusColumn): void
    {
        $first = self::HEADER_ROW + 1;
        $lastRow = self::HEADER_ROW + count($rows);
        $lastColumn = Coordinate::stringFromColumnIndex(count($columns));

        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $style = ['alignment' => ['horizontal' => $alignments[$index], 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => $wraps[$index]]];

            if ($column['format'] !== self::TEXT) {
                $style['numberFormat'] = ['formatCode' => $column['format']];
            }

            $sheet->getStyle("{$letter}{$first}:{$letter}{$lastRow}")->applyFromArray($style);
        }

        $statusColours = [];

        foreach (StockStatus::cases() as $status) {
            $statusColours[$status->label()] = self::STATUS_COLOURS[$status->color()] ?? '111827';
        }

        foreach ($rows as $rowIndex => $values) {
            $row = $first + $rowIndex;
            $lines = 1;

            if ($rowIndex % 2 === 1) {
                $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F9FAFB']]]);
            }

            foreach ($columns as $index => $column) {
                $format = $formats[$rowIndex][$index] ?? $column['format'];
                $coordinate = Coordinate::stringFromColumnIndex($index + 1).$row;

                $this->cell($sheet, $coordinate, $values[$index] ?? null, $format);

                if ($wraps[$index] && $format === self::TEXT) {
                    $lines = max($lines, $this->lineCount((string) ($values[$index] ?? ''), $widths[$index] - 2));
                }

                $style = [];

                if ($format !== $column['format']) {
                    $style['numberFormat'] = ['formatCode' => $format === self::TEXT ? 'General' : $format];
                }

                $statusColour = $index === $statusColumn ? ($statusColours[(string) ($values[$index] ?? '')] ?? null) : null;

                if ($statusColour !== null) {
                    $style['font'] = ['bold' => true, 'color' => ['rgb' => $statusColour]];
                }

                if ($style !== []) {
                    $sheet->getStyle($coordinate)->applyFromArray($style);
                }
            }

            // 409 points is the tallest row Excel allows.
            $sheet->getRowDimension($row)->setRowHeight($lines === 1 ? self::ROW_HEIGHT : min(409, 15 * $lines + 5));
        }
    }

    /** How many printed lines the text needs in a cell this many characters wide. */
    private function lineCount(string $value, float $width): int
    {
        return (int) array_sum(array_map(fn (string $line): int => max(1, (int) ceil(mb_strlen($line) / $width)), explode("\n", $value)));
    }

    /**
     * The row under the table. Its SUM()s are the only formulas in the workbook:
     * they are built from column letters and row numbers, never from data.
     *
     * @param  non-empty-list<Column>  $columns
     * @param  non-empty-list<int<1, max>>  $totals
     * @param  array<int, string>  $alignments
     */
    private function writeTotals(Worksheet $sheet, array $columns, array $totals, array $alignments, int $lastRow): void
    {
        $row = $lastRow + 1;
        $first = self::HEADER_ROW + 1;

        $this->text($sheet, 'A'.$row, 'Total');

        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $style = [
                'font' => ['bold' => true],
                'alignment' => ['horizontal' => $index === 0 ? Alignment::HORIZONTAL_LEFT : $alignments[$index], 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '374151']]],
            ];

            if (in_array($index, $totals, true)) {
                $sheet->getCell($letter.$row)->setValueExplicit("=SUM({$letter}{$first}:{$letter}{$lastRow})", DataType::TYPE_FORMULA);
                $style['numberFormat'] = ['formatCode' => $column['format']];
            }

            $sheet->getStyle($letter.$row)->applyFromArray($style);
        }

        $sheet->getRowDimension($row)->setRowHeight(self::ROW_HEIGHT);
    }

    /** Red for the lowest values, through amber, to neutral for the highest. */
    private function addColourScale(Worksheet $sheet, string $column, int $lastRow): void
    {
        $range = $column.(self::HEADER_ROW + 1).':'.$column.$lastRow;

        $scale = (new ConditionalColorScale)
            ->setMinimumConditionalFormatValueObject(new ConditionalFormatValueObject('min'))
            ->setMidpointConditionalFormatValueObject(new ConditionalFormatValueObject('percentile', 50))
            ->setMaximumConditionalFormatValueObject(new ConditionalFormatValueObject('max'))
            ->setMinimumColor(new Color('FFFCA5A5'))
            ->setMidpointColor(new Color('FFFDE68A'))
            ->setMaximumColor(new Color('FFF9FAFB'))
            ->setSqRef($range, $sheet);

        $conditional = (new Conditional)->setConditionType(Conditional::CONDITION_COLORSCALE)->setColorScale($scale);

        $sheet->getStyle($range)->setConditionalStyles([$conditional]);
    }

    /**
     * Text is always an explicit string cell, so it can never be a formula.
     * Text that starts with = + - @ or a tab / carriage return also gets a
     * leading apostrophe, so it stays inert if the sheet is re-exported to CSV.
     * So does text starting with an OOXML escape such as "_x003d_", which Excel
     * decodes into the character it names.
     */
    private function text(Worksheet $sheet, string $coordinate, string $value): void
    {
        $value = $this->clean($value);

        if ($value !== '' && (in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) || preg_match('/^_x[0-9a-f]{4}_/i', $value) === 1)) {
            $value = "'".$value;
        }

        // Excel's limit for one cell.
        $sheet->getCell($coordinate)->setValueExplicit(mb_substr($value, 0, self::MAX_CELL_LENGTH), DataType::TYPE_STRING);
    }

    /**
     * Drop invalid UTF-8 and the characters XML 1.0 forbids, which would
     * otherwise leave a workbook Excel cannot open.
     */
    public function clean(string $value): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', mb_scrub($value, 'UTF-8'));
    }

    private function cell(Worksheet $sheet, string $coordinate, mixed $value, string $format): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($format === self::DATE || $format === self::DATETIME) {
            $date = $value instanceof \DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value);

            $sheet->getCell($coordinate)->setValueExplicit(Date::PHPToExcel($format === self::DATE ? $date->startOfDay() : $date), DataType::TYPE_NUMERIC);

            return;
        }

        if (is_int($value) || is_float($value)) {
            $sheet->getCell($coordinate)->setValueExplicit($value, DataType::TYPE_NUMERIC);

            return;
        }

        $this->text($sheet, $coordinate, (string) $value);
    }

    /**
     * @param  array<int, array<int, non-empty-string>>  $formats
     */
    private function isNumeric(string $columnFormat, array $formats, int $index): bool
    {
        if ($columnFormat !== self::TEXT) {
            return true;
        }

        foreach ($formats as $row) {
            if (isset($row[$index]) && $row[$index] !== self::TEXT) {
                return true;
            }
        }

        return false;
    }

    /**
     * Column widths from this sheet's own content, clamped.
     *
     * @param  SheetPlan  $plan
     * @return array<int<0, max>, float>
     */
    private function columnWidths(array $plan): array
    {
        $rows = $plan['table']['rows'];
        $formats = $plan['table']['formats'] ?? [];
        $widths = [];

        foreach ($plan['table']['columns'] as $index => $column) {
            // Headers of a filtered table need room for the filter arrow too.
            $width = mb_strlen($column['header']) + ($rows === [] ? 2 : 6);

            foreach ($rows as $rowIndex => $row) {
                $width = max($width, $this->displayLength($row[$index] ?? null, $formats[$rowIndex][$index] ?? $column['format']));
            }

            if ($rows !== [] && in_array($index, $plan['table']['totals'] ?? [], true)) {
                $sum = array_sum(array_map(fn (array $row): float => (float) ($row[$index] ?? 0), $rows));
                $width = max($width, $this->displayLength($sum, $column['format']) + 1);
            }

            $widths[$index] = (float) max(self::MIN_WIDTH, min($column['maxWidth'] ?? self::MAX_WIDTH, $width + 2));
        }

        return $widths;
    }

    private function displayLength(mixed $value, string $format): int
    {
        return match (true) {
            $value === null => 0,
            $format === self::DATE => 13,
            $format === self::DATETIME => 22,
            $format === self::CURRENCY && is_numeric($value) => mb_strlen(number_format((float) $value, 2)) + 2,
            is_int($value) || is_float($value) => mb_strlen(number_format((float) $value, $format === self::PERCENT ? 1 : 0)) + 1,
            // The longest line of a multi-line value.
            default => max(array_map(mb_strlen(...), explode("\n", (string) $value))),
        };
    }
}

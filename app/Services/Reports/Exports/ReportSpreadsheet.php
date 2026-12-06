<?php

namespace App\Services\Reports\Exports;

use App\Enums\AdjustmentType;
use App\Enums\ReportSection;
use App\Enums\RequisitionStatus;
use App\Enums\StockStatus;
use App\Http\Requests\ReportFilterRequest;
use App\Services\Reports\Charts\ReportCharts;
use App\Services\Reports\ReportPeriod;
use App\Support\DocumentLogo;
use App\Support\PropertySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\GridLines;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Worksheet\Table\TableStyle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds the report workbook: a "Report Info" sheet, then one sheet per
 * section. Every sheet has the entity header with the logo, a real Excel
 * Table (banded rows and filter buttons) and, where it makes sense, a native
 * Excel chart that reads the sheet's own cells.
 *
 * @phpstan-type Column array{header: string, format: string}
 * @phpstan-type SheetTable array{columns: list<Column>, rows: list<list<mixed>>, formats?: list<array<int, string>>}
 */
class ReportSpreadsheet
{
    private const FONT = 'Calibri';

    private const CURRENCY = '"₱"#,##0.00';

    private const CURRENCY_AXIS = '"₱"#,##0';

    private const INTEGER = '#,##0';

    private const DATE = 'mmm d, yyyy';

    private const PERCENT = '0.0%';

    private const TEXT = '@';

    /** First row of the table (the header row); rows 1-3 are the title block, row 4 is empty. */
    private const TABLE_ROW = 5;

    private const CHART_COLUMNS = 9;

    private const CHART_ROWS = 18;

    private const MIN_WIDTH = 10;

    private const MAX_WIDTH = 45;

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function download(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy, string $filename): StreamedResponse
    {
        $spreadsheet = $this->build($period, $blocks, $request, $generatedBy);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->setIncludeCharts(true);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function build(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy): Spreadsheet
    {
        $entity = PropertySettings::entityName();

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator($generatedBy)
            ->setTitle('Inventory Analytics Report')
            ->setSubject($period->label())
            ->setCompany($entity);
        $spreadsheet->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(11);

        $this->infoSheet($spreadsheet->getActiveSheet(), $entity, $period, $blocks, $request, $generatedBy);

        foreach ($blocks as $block) {
            $this->sectionSheet($spreadsheet->createSheet(), $entity, $block['section'], $block['data'], $period);
        }

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $sheet->setSelectedCell('A1');
        }
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /* ------------------------------------------------------------------ */
    /* Sheets */
    /* ------------------------------------------------------------------ */

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    private function infoSheet(Worksheet $sheet, string $entity, ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy): void
    {
        $sheet->setTitle('Report Info');

        $sections = collect($blocks)->pluck('section');
        $snapshots = $sections->filter(fn (ReportSection $s): bool => $s->isSnapshot())->map(fn (ReportSection $s): string => $s->label());

        $rows = [
            ['Range', ReportPeriod::RANGES[$period->range] ?? $period->range, self::TEXT],
            ['Period', $period->label(), self::TEXT],
            ['From', $period->start->toDateString(), self::DATE],
            ['To', $period->end->toDateString(), self::DATE],
            ['Previous period from', $period->previousStart->toDateString(), self::DATE],
            ['Previous period to', $period->previousEnd->toDateString(), self::DATE],
            ['Grouped by', $period->bucket, self::TEXT],
            ['Row limit', $request->limit() ?? 'All (max '.ReportFilterRequest::MAX_LIMIT.')', self::TEXT],
            ['Expiring within (days)', $request->expiringDays(), self::INTEGER],
            ['Sections', $sections->map(fn (ReportSection $s): string => $s->label())->implode(', '), self::TEXT],
            ['Generated by', $generatedBy, self::TEXT],
            ['Generated at', now()->format('Y-m-d H:i:s'), self::TEXT],
            ['Timezone', (string) config('app.timezone'), self::TEXT],
            ['Snapshot sections', $snapshots->isEmpty() ? 'None' : $snapshots->implode(', ').' show current stock as of '.today()->toDateString().' and ignore the date range.', self::TEXT],
        ];

        $columns = [
            ['header' => 'Setting', 'format' => self::TEXT],
            ['header' => 'Value', 'format' => self::TEXT],
        ];

        $this->header($sheet, $entity, 'Inventory Analytics Report', 'Period: '.$period->label(), 2);
        $this->table($sheet, 'Report_Info', $columns, array_map(fn (array $r): array => [$r[0], $r[1]], $rows), array_map(fn (array $r): array => [1 => $r[2]], $rows));
        $this->finishSheet($sheet, 'zinc', count($columns));
    }

    private function sectionSheet(Worksheet $sheet, string $entity, ReportSection $section, mixed $data, ReportPeriod $period): void
    {
        $sheet->setTitle(mb_substr($section->label(), 0, 31));

        $subtitle = $section->isSnapshot()
            ? 'Snapshot as of '.today()->toDateString().' (current stock, ignores the date range)'
            : 'Period: '.$period->label();

        $table = match ($section) {
            ReportSection::Summary => $this->summaryTable($data),
            ReportSection::Movement => $this->movementTable($data),
            ReportSection::StockHealth => $this->stockHealthTable($data),
            ReportSection::ReorderItems => $this->reorderTable($this->items($data)),
            ReportSection::ReceivingBySupplier => $this->supplierTable($this->items($data)),
            ReportSection::StockByLocation => $this->locationTable($this->items($data)),
            ReportSection::TopIssued => $this->topIssuedTable($this->items($data)),
            ReportSection::AdjustmentsByType => $this->adjustmentsTable($this->items($data)),
            ReportSection::RequisitionsByStatus => $this->requisitionsTable($this->items($data)),
            ReportSection::Expiring => $this->expiringTable($this->items($data)),
        };

        $columns = $table['columns'];
        $rows = $table['rows'];

        $this->header($sheet, $entity, 'Inventory Analytics Report – '.$section->label(), $subtitle, count($columns));
        $this->table($sheet, 'Report_'.Str::studly(str_replace('-', ' ', $section->value)), $columns, $rows, $table['formats'] ?? null);

        if ($section === ReportSection::Summary && $rows !== []) {
            $this->colourChanges($sheet, count($rows));
        }

        if ($rows !== []) {
            $this->addChart($sheet, $section, $data, count($columns), count($rows));
        }

        $this->finishSheet($sheet, $this->tabTone($section), count($columns));
    }

    private function tabTone(ReportSection $section): string
    {
        return match ($section) {
            ReportSection::Summary, ReportSection::TopIssued => 'sky',
            ReportSection::Movement, ReportSection::ReceivingBySupplier, ReportSection::StockHealth => 'emerald',
            ReportSection::ReorderItems => 'amber',
            ReportSection::StockByLocation, ReportSection::RequisitionsByStatus => 'violet',
            ReportSection::AdjustmentsByType => 'orange',
            ReportSection::Expiring => 'red',
        };
    }

    /**
     * Gridlines off, header rows frozen, tab colour and a clean print setup.
     */
    private function finishSheet(Worksheet $sheet, string $tone, int $columnCount): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(20);
        $sheet->getTabColor()->setRGB(ltrim(ReportCharts::TONES[$tone] ?? ReportCharts::TONES['zinc'], '#'));
        $sheet->freezePane('A'.(self::TABLE_ROW + 1));

        $setup = $sheet->getPageSetup();
        $setup->setPaperSize(PageSetup::PAPERSIZE_A4);
        $setup->setOrientation($columnCount >= 6 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        $setup->setFitToPage(true);
        $setup->setFitToWidth(1);
        $setup->setFitToHeight(0);
        $setup->setRowsToRepeatAtTopByStartAndEnd(self::TABLE_ROW, self::TABLE_ROW);

        $sheet->getHeaderFooter()->setOddFooter('&L'.str_replace('&', '&&', (string) $sheet->getTitle()).'&RPage &P of &N');
    }

    /* ------------------------------------------------------------------ */
    /* Tables */
    /* ------------------------------------------------------------------ */

    /**
     * Metric | Value | vs previous period.
     *
     * @param  array<string, mixed>  $data
     * @return SheetTable
     */
    private function summaryTable(array $data): array
    {
        $percent = fn (?float $value): ?float => $value === null ? null : $value / 100;

        $metrics = [
            ['Stock value', $data['stock_value'], self::CURRENCY, null],
            ['Stock units', $data['stock_units'], self::INTEGER, null],
            ['Expired stock value', $data['expired_value'], self::CURRENCY, null],
            ['Units received', $data['received'], self::INTEGER, $percent($data['received_delta'])],
            ['Units issued', $data['issued'], self::INTEGER, $percent($data['issued_delta'])],
            ['Units adjusted', $data['adjusted'], self::INTEGER, null],
            ['Units adjusted in previous period', $data['adjusted_previous'], self::INTEGER, null],
            ['Items needing reorder', $data['needs_reorder'], self::INTEGER, null],
            ['Items out of stock', $data['out_of_stock'], self::INTEGER, null],
            ['Batches expiring within 30 days', $data['expiring_soon'], self::INTEGER, null],
        ];

        return [
            'columns' => [
                ['header' => 'Metric', 'format' => self::TEXT],
                ['header' => 'Value', 'format' => self::INTEGER],
                ['header' => 'vs previous period', 'format' => self::PERCENT],
            ],
            'rows' => array_map(fn (array $m): array => [$m[0], $m[1], $m[3]], $metrics),
            'formats' => array_map(fn (array $m): array => [1 => $m[2], 2 => self::PERCENT], $metrics),
        ];
    }

    /**
     * @param  list<array{date: string, received: int, issued: int, written_down: int}>  $data
     * @return SheetTable
     */
    private function movementTable(array $data): array
    {
        return [
            'columns' => [
                ['header' => 'Period starting', 'format' => self::DATE],
                ['header' => 'Received', 'format' => self::INTEGER],
                ['header' => 'Issued', 'format' => self::INTEGER],
                ['header' => 'Written down', 'format' => self::INTEGER],
            ],
            'rows' => array_map(fn (array $r): array => [$r['date'], $r['received'], $r['issued'], $r['written_down']], $data),
        ];
    }

    /**
     * @param  array{out: int, critical: int, reorder: int, healthy: int}  $data
     * @return SheetTable
     */
    private function stockHealthTable(array $data): array
    {
        return [
            'columns' => [
                ['header' => 'Status', 'format' => self::TEXT],
                ['header' => 'Items', 'format' => self::INTEGER],
            ],
            'rows' => [
                ['Out of stock', $data['out']],
                ['Critical', $data['critical']],
                ['Reorder', $data['reorder']],
                ['Healthy', $data['healthy']],
            ],
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function reorderTable(Collection $data): array
    {
        $rows = array_values($data->map(fn (mixed $item): array => [
            data_get($item, 'item_code'),
            data_get($item, 'name'),
            ($health = data_get($item, 'health')) ? StockStatus::from((string) $health)->label() : null,
            (int) data_get($item, 'available_qty'),
            (int) data_get($item, 'minimum_stock'),
            (int) data_get($item, 'reorder_level'),
            (int) data_get($item, 'shortfall'),
            data_get($item, 'unit'),
            data_get($item, 'last_received_at'),
        ])->all());

        return [
            'columns' => [
                ['header' => 'Item code', 'format' => self::TEXT],
                ['header' => 'Item', 'format' => self::TEXT],
                ['header' => 'Status', 'format' => self::TEXT],
                ['header' => 'Available', 'format' => self::INTEGER],
                ['header' => 'Minimum', 'format' => self::INTEGER],
                ['header' => 'Reorder level', 'format' => self::INTEGER],
                ['header' => 'Shortfall', 'format' => self::INTEGER],
                ['header' => 'Unit', 'format' => self::TEXT],
                ['header' => 'Last received', 'format' => self::DATE],
            ],
            'rows' => $rows,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function supplierTable(Collection $data): array
    {
        return [
            'columns' => [
                ['header' => 'Supplier', 'format' => self::TEXT],
                ['header' => 'Value received', 'format' => self::CURRENCY],
                ['header' => 'Units', 'format' => self::INTEGER],
                ['header' => 'Purchased value', 'format' => self::CURRENCY],
                ['header' => 'Donated value', 'format' => self::CURRENCY],
                ['header' => 'Deliveries', 'format' => self::INTEGER],
            ],
            'rows' => array_values($data->map(fn (array $r): array => [$r['supplier'], $r['value'], $r['units'], $r['purchased_value'], $r['donated_value'], $r['deliveries']])->all()),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function locationTable(Collection $data): array
    {
        return [
            'columns' => [
                ['header' => 'Location', 'format' => self::TEXT],
                ['header' => 'Usable value', 'format' => self::CURRENCY],
                ['header' => 'Units', 'format' => self::INTEGER],
            ],
            'rows' => array_values($data->map(fn (array $r): array => [$r['location'], $r['value'], $r['units']])->all()),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function topIssuedTable(Collection $data): array
    {
        return [
            'columns' => [
                ['header' => 'Item', 'format' => self::TEXT],
                ['header' => 'Units issued', 'format' => self::INTEGER],
            ],
            'rows' => array_values($data->map(fn (array $r): array => [$r['item'], $r['units']])->all()),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function adjustmentsTable(Collection $data): array
    {
        return [
            'columns' => [
                ['header' => 'Type', 'format' => self::TEXT],
                ['header' => 'Adjustments', 'format' => self::INTEGER],
                ['header' => 'Net units', 'format' => self::INTEGER],
            ],
            'rows' => array_values($data->map(fn (array $r): array => [$r['label'], $r['count'], $r['units']])->all()),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function requisitionsTable(Collection $data): array
    {
        return [
            'columns' => [
                ['header' => 'Status', 'format' => self::TEXT],
                ['header' => 'Requisitions', 'format' => self::INTEGER],
            ],
            'rows' => array_values($data->map(fn (array $r): array => [$r['label'], $r['count']])->all()),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function expiringTable(Collection $data): array
    {
        return [
            'columns' => [
                ['header' => 'Item code', 'format' => self::TEXT],
                ['header' => 'Item', 'format' => self::TEXT],
                ['header' => 'Batch', 'format' => self::TEXT],
                ['header' => 'Lot', 'format' => self::TEXT],
                ['header' => 'Expiry date', 'format' => self::DATE],
                ['header' => 'Days left', 'format' => self::INTEGER],
                ['header' => 'Remaining', 'format' => self::INTEGER],
                ['header' => 'Unit', 'format' => self::TEXT],
                ['header' => 'Value', 'format' => self::CURRENCY],
            ],
            'rows' => array_values($data->map(fn (array $r): array => [$r['item_code'], $r['item'], $r['batch_number'], $r['lot_number'], $r['expiry_date'], $r['days_left'], $r['remaining_qty'], $r['unit'], $r['value']])->all()),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Layout */
    /* ------------------------------------------------------------------ */

    /**
     * Rows 1-3 on a white background: the logo sits in A1 (spanning the three
     * rows) and the text block starts in column B, merged across the table.
     * A thin rule closes row 3, row 4 is empty and the table starts in row 5.
     */
    private function header(Worksheet $sheet, string $entity, string $reportType, string $subtitle, int $columnCount): void
    {
        $last = $this->column(max($columnCount, 4));

        foreach ([1 => 24, 2 => 22, 3 => 20, 4 => 10] as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        if (($logo = DocumentLogo::path()) !== null) {
            $drawing = new Drawing;
            $drawing->setName('Logo');
            $drawing->setPath($logo);
            $drawing->setHeight(66);
            $drawing->setCoordinates('A1');
            $drawing->setOffsetX(6);
            $drawing->setOffsetY(3);
            $drawing->setWorksheet($sheet);
        }

        foreach ([1 => $entity, 2 => $reportType, 3 => $subtitle] as $row => $text) {
            $sheet->mergeCells("B{$row}:{$last}{$row}");
            $this->writeText($sheet, "B{$row}", $text);
        }

        $sheet->getStyle("A1:{$last}3")->getAlignment()
            ->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('111827');
        $sheet->getStyle('B2')->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('374151');
        $sheet->getStyle('B3')->getFont()->setSize(10)->getColor()->setRGB('6B7280');
        $sheet->getStyle("A3:{$last}3")->getBorders()->getBottom()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
    }

    /**
     * An Excel Table on the header row and data (banded rows, filter buttons);
     * real number, currency and date cells; column widths from content.
     *
     * @param  list<Column>  $columns
     * @param  list<list<mixed>>  $rows
     * @param  ?list<array<int, string>>  $rowFormats  per-row format overrides by column index
     */
    private function table(Worksheet $sheet, string $name, array $columns, array $rows, ?array $rowFormats = null): void
    {
        $headerRow = self::TABLE_ROW;
        $lastColumn = $this->column(count($columns));
        $endRow = $headerRow + max(count($rows), 1);

        foreach ($columns as $index => $column) {
            $this->writeText($sheet, $this->column($index + 1).$headerRow, $column['header']);
        }

        $widths = array_map(fn (array $c): int => mb_strlen($c['header']) + 4, $columns);
        $heights = [];

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $headerRow + 1 + $rowIndex;

            foreach ($columns as $colIndex => $column) {
                $format = $rowFormats[$rowIndex][$colIndex] ?? $column['format'];
                $value = $row[$colIndex] ?? null;
                $this->writeValue($sheet, $this->column($colIndex + 1).$excelRow, $value, $format);
                $widths[$colIndex] = max($widths[$colIndex], $this->displayLength($value, $format));
            }
        }

        // Widths from content, clamped; long text wraps and the row grows to fit.
        foreach ($columns as $colIndex => $column) {
            $width = max(self::MIN_WIDTH, min(self::MAX_WIDTH, $widths[$colIndex] + 2));
            $width = $colIndex === 0 ? max($width, 14) : $width;
            $sheet->getColumnDimensionByColumn($colIndex + 1)->setWidth($width);

            foreach ($rows as $rowIndex => $row) {
                $value = $row[$colIndex] ?? null;

                if (is_string($value) && mb_strlen($value) > $width - 1 && ($rowFormats[$rowIndex][$colIndex] ?? $column['format']) === self::TEXT) {
                    $excelRow = $headerRow + 1 + $rowIndex;
                    $sheet->getStyle($this->column($colIndex + 1).$excelRow)->getAlignment()->setWrapText(true);
                    $heights[$excelRow] = max($heights[$excelRow] ?? 20, (int) ceil(mb_strlen($value) / max($width - 2, 1)) * 15 + 5);
                }
            }
        }

        foreach ($heights as $excelRow => $height) {
            $sheet->getRowDimension($excelRow)->setRowHeight($height);
        }

        $sheet->getRowDimension($headerRow)->setRowHeight(28);
        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$endRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        // Numbers (and their headers) read better right-aligned.
        foreach ($columns as $colIndex => $column) {
            $letter = $this->column($colIndex + 1);
            $numeric = $column['format'] !== self::TEXT || ($rowFormats !== null && collect($rowFormats)->contains(fn (array $f): bool => isset($f[$colIndex]) && $f[$colIndex] !== self::TEXT));

            if ($numeric) {
                $sheet->getStyle("{$letter}{$headerRow}:{$letter}{$endRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        if ($rows !== []) {
            $style = (new TableStyle(TableStyle::TABLE_STYLE_MEDIUM2))->setShowRowStripes(true);
            $table = new Table("A{$headerRow}:{$lastColumn}{$endRow}", $name);
            $table->setStyle($style);
            $sheet->addTable($table);
        }
    }

    /**
     * Green for an increase, red for a decrease in the "vs previous period" column.
     */
    private function colourChanges(Worksheet $sheet, int $rowCount): void
    {
        $range = 'C'.(self::TABLE_ROW + 1).':C'.(self::TABLE_ROW + $rowCount);

        $conditions = [];
        foreach ([[Conditional::OPERATOR_GREATERTHAN, '15803D'], [Conditional::OPERATOR_LESSTHAN, 'B91C1C']] as [$operator, $colour]) {
            $condition = new Conditional;
            $condition->setConditionType(Conditional::CONDITION_CELLIS);
            $condition->setOperatorType($operator);
            $condition->addCondition('0');
            $condition->getStyle()->getFont()->setBold(true)->getColor()->setRGB($colour);
            $conditions[] = $condition;
        }

        $sheet->getStyle($range)->setConditionalStyles($conditions);
    }

    /* ------------------------------------------------------------------ */
    /* Cells */
    /* ------------------------------------------------------------------ */

    /**
     * Text is always stored as a string and, when it starts with = + - @ (or a
     * control character), prefixed with an apostrophe so no app can run it as a
     * formula.
     */
    private function writeText(Worksheet $sheet, string $coordinate, string $value): void
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'".$value;
        }

        $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
    }

    private function writeValue(Worksheet $sheet, string $coordinate, mixed $value, string $format): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $style = $sheet->getStyle($coordinate)->getNumberFormat();

        if ($format === self::DATE) {
            $date = $value instanceof \DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value);
            $sheet->setCellValueExplicit($coordinate, Date::PHPToExcel($date->startOfDay()), DataType::TYPE_NUMERIC);
            $style->setFormatCode(self::DATE);

            return;
        }

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_NUMERIC);
            $style->setFormatCode($format === self::TEXT ? NumberFormat::FORMAT_GENERAL : $format);

            return;
        }

        $this->writeText($sheet, $coordinate, (string) $value);
    }

    /**
     * Rough width in characters of a value once formatted.
     */
    private function displayLength(mixed $value, string $format): int
    {
        return match (true) {
            $value === null => 0,
            $format === self::DATE => 13,
            $format === self::CURRENCY && is_numeric($value) => mb_strlen(number_format((float) $value, 2)) + 2,
            is_int($value) || is_float($value) => mb_strlen(number_format((float) $value, $format === self::PERCENT ? 1 : 0)) + 1,
            default => mb_strlen((string) $value),
        };
    }

    /**
     * @return Collection<int, mixed>
     */
    private function items(mixed $data): Collection
    {
        return collect(is_iterable($data) ? iterator_to_array($data, false) : []);
    }

    private function column(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index);
    }

    /* ------------------------------------------------------------------ */
    /* Charts */
    /* ------------------------------------------------------------------ */

    private function addChart(Worksheet $sheet, ReportSection $section, mixed $data, int $columnCount, int $rowCount): void
    {
        $first = self::TABLE_ROW + 1;
        $last = $first + $rowCount - 1;
        $name = "'".str_replace("'", "''", (string) $sheet->getTitle())."'";
        $range = fn (string $column): string => "{$name}!\${$column}\${$first}:\${$column}\${$last}";
        $header = fn (string $column): string => $name.'!$'.$column.'$'.self::TABLE_ROW;
        $tone = fn (string $key): string => ltrim(ReportCharts::TONES[$key] ?? ReportCharts::TONES['zinc'], '#');

        $categories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $range('A'), null, $rowCount)];
        $type = DataSeries::TYPE_BARCHART;
        $direction = DataSeries::DIRECTION_COL;
        $grouping = DataSeries::GROUPING_CLUSTERED;
        $valueFormat = self::INTEGER;
        $showLegend = false;
        $plotLayout = null;
        $categoryFormat = null;

        $valueSeries = fn (string $column, string|array $fill, string $format): DataSeriesValues => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $range($column), $format, $rowCount, [], null, $fill);
        $label = fn (string $column): DataSeriesValues => new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $header($column), null, 1);

        switch ($section) {
            case ReportSection::Movement:
                $type = DataSeries::TYPE_LINECHART;
                $grouping = DataSeries::GROUPING_STANDARD;
                $showLegend = true;
                $categoryFormat = 'mmm d';
                $categories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $range('A'), self::DATE, $rowCount)];
                $labels = [$label('B'), $label('C'), $label('D')];
                $series = [$valueSeries('B', $tone('emerald'), self::INTEGER), $valueSeries('C', $tone('sky'), self::INTEGER), $valueSeries('D', $tone('red'), self::INTEGER)];
                break;
            case ReportSection::StockHealth:
                $type = DataSeries::TYPE_DONUTCHART;
                $grouping = null;
                $direction = null;
                $showLegend = true;
                $plotLayout = (new Layout)->setShowPercent(true)->setShowVal(false)->setShowCatName(false);
                $labels = [$label('B')];
                $series = [$valueSeries('B', [$tone('red'), $tone('orange'), $tone('amber'), $tone('emerald')], self::INTEGER)];
                break;
            case ReportSection::ReceivingBySupplier:
                $valueFormat = self::CURRENCY_AXIS;
                $labels = [$label('B')];
                $series = [$valueSeries('B', $tone('emerald'), self::CURRENCY)];
                break;
            case ReportSection::StockByLocation:
                $valueFormat = self::CURRENCY_AXIS;
                $labels = [$label('B')];
                $series = [$valueSeries('B', $tone('violet'), self::CURRENCY)];
                break;
            case ReportSection::TopIssued:
                $labels = [$label('B')];
                $series = [$valueSeries('B', $tone('sky'), self::INTEGER)];
                break;
            case ReportSection::AdjustmentsByType:
                $labels = [$label('B')];
                $series = [$valueSeries('B', $this->items($data)->map(fn (mixed $r): string => $tone(data_get($r, 'type') instanceof AdjustmentType ? data_get($r, 'type')->color() : 'zinc'))->values()->all(), self::INTEGER)];
                break;
            case ReportSection::RequisitionsByStatus:
                $labels = [$label('B')];
                $series = [$valueSeries('B', $this->items($data)->map(fn (mixed $r): string => $tone(data_get($r, 'status') instanceof RequisitionStatus ? data_get($r, 'status')->color() : 'zinc'))->values()->all(), self::INTEGER)];
                break;
            default:
                return;
        }

        $dataSeries = new DataSeries($type, $grouping, range(0, count($series) - 1), $labels, $categories, $series, $direction);

        $plotArea = new PlotArea($plotLayout, [$dataSeries]);
        if ($type === DataSeries::TYPE_BARCHART) {
            $plotArea->setGapWidth(60);
        }

        $xAxis = null;
        $yAxis = null;
        $gridlines = null;
        if ($type !== DataSeries::TYPE_DONUTCHART) {
            $yAxis = new Axis;
            $yAxis->setAxisNumberProperties($valueFormat, true, 0);
            $xAxis = new Axis;
            if ($categoryFormat !== null) {
                $xAxis->setAxisNumberProperties($categoryFormat, true, 0);
            }
            $gridlines = new GridLines;
        }

        $chart = new Chart(
            'chart_'.$section->value,
            new Title($section->label()),
            $showLegend ? new Legend(Legend::POSITION_BOTTOM, null, false) : null,
            $plotArea,
            true,
            DataSeries::EMPTY_AS_GAP,
            null,
            null,
            $xAxis,
            $yAxis,
            $gridlines,
        );

        // One blank column between the table and the chart.
        $startColumn = $columnCount + 2;
        $chart->setTopLeftPosition($this->column($startColumn).self::TABLE_ROW);
        $chart->setBottomRightPosition($this->column($startColumn + self::CHART_COLUMNS).(self::TABLE_ROW + self::CHART_ROWS));
        $sheet->addChart($chart);
    }
}

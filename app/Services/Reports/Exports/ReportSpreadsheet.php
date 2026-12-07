<?php

namespace App\Services\Reports\Exports;

use App\Enums\AdjustmentType;
use App\Enums\ReportSection;
use App\Enums\RequisitionStatus;
use App\Enums\StockStatus;
use App\Http\Requests\ReportFilterRequest;
use App\Services\Reports\Charts\ReportCharts;
use App\Services\Reports\ReportPeriod;
use App\Support\PropertySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\AxisText;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\ChartColor;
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
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalColorScale;
use PhpOffice\PhpSpreadsheet\Style\ConditionalFormatting\ConditionalFormatValueObject;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Writes the report workbook with PhpSpreadsheet: a "Report Info" sheet, then one
 * sheet per section. Every sheet has the entity header (rows 1-3), a styled
 * table header in row 5 with an autofilter, and real number, currency, percent
 * and date cells. Sheets where a sum means something end in a totals row, and
 * the sections the PDF charts also get a native Excel chart.
 *
 * All text goes in as explicit string cells (never through setCellValue() or
 * fromArray(), whose value binder turns text starting with "=" into a formula),
 * so item or supplier names can never run as formulas. The only formulas in the
 * workbook are the SUM()s of the totals rows.
 *
 * @phpstan-type Column array{header: string, format: non-empty-string, align?: non-empty-string, maxWidth?: int}
 * @phpstan-type SheetTable array{columns: non-empty-list<Column>, rows: list<list<mixed>>, formats?: list<array<int, non-empty-string>>, totals?: non-empty-list<int<1, max>>, statusColumn?: int<0, max>, scaleColumn?: int<0, max>}
 * @phpstan-type SheetPlan array{name: string, reportType: string, subtitle: string, table: SheetTable, chart: ?ReportSection}
 */
class ReportSpreadsheet
{
    private const CURRENCY = '"₱"#,##0.00;[Red]-"₱"#,##0.00';

    private const INTEGER = '#,##0;[Red]-#,##0';

    private const DATE = 'mmm d, yyyy';

    private const PERCENT = '0.0%;[Red]-0.0%';

    private const TEXT = '@';

    /** The table header row; rows 1-3 are the title block and row 4 is empty. */
    private const HEADER_ROW = 5;

    private const MIN_WIDTH = 10;

    private const MAX_WIDTH = 45;

    private const ROW_HEIGHT = 20;

    /** Bar charts draw the first rows only; their tables are sorted biggest first. */
    private const CHART_BARS = 25;

    /** How many default-width columns a chart spans. */
    private const CHART_COLUMNS = 10;

    /** Printable height of a landscape A4 page, in points, with the margins set here. */
    private const PAGE_HEIGHT = 500;

    /** Line series with this many points or fewer show them; one point has no line. */
    private const MARKED_POINTS = 12;

    /** The title block is merged at least this wide (column width units, about a portrait page). */
    private const TITLE_WIDTH = 90;

    /** Value-axis labels for peso charts: short enough not to run together. */
    private const AXIS_CURRENCY = '[>=1000000]"₱"#,##0.0,,"M";[>=1000]"₱"#,##0.0,"K";"₱"#,##0';

    /** @var array<string, string> Readable text shades of the StockStatus colours. */
    private const STATUS_COLOURS = [
        'red' => 'DC2626',
        'orange' => 'EA580C',
        'amber' => 'B45309',
        'green' => '059669',
    ];

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function download(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($period, $blocks, $request, $generatedBy): void {
            $path = $this->build($period, $blocks, $request, $generatedBy);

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
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function build(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy): string
    {
        $entity = PropertySettings::entityName();
        $plans = $this->plans($period, $blocks, $request, $generatedBy);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $spreadsheet->getProperties()
            ->setTitle('Inventory Analytics Report')
            ->setSubject($this->clean($period->label()))
            ->setCompany($this->clean((string) config('app.name')))
            ->setCreator($this->clean($generatedBy))
            ->setLastModifiedBy($this->clean($generatedBy));

        $path = (string) tempnam(sys_get_temp_dir(), 'report-');

        try {
            foreach ($plans as $sheetIndex => $plan) {
                $sheet = $sheetIndex === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
                $sheet->setTitle($plan['name']);

                $widths = $this->columnWidths($plan);

                $this->setUpSheet($sheet, $widths, $plan['chart'] !== null);
                $this->writeRows($sheet, $entity, $plan, $widths);

                if ($plan['chart'] !== null) {
                    $this->addChart($sheet, $plan['chart'], $plan['table']);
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
    /* Plans */
    /* ------------------------------------------------------------------ */

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     * @return list<SheetPlan>
     */
    private function plans(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy): array
    {
        $plans = [$this->infoPlan($period, $blocks, $request, $generatedBy)];

        foreach ($blocks as $block) {
            $section = $block['section'];
            $table = $this->tableFor($section, $block['data']);
            // The block carries the PDF chart, which is null when there is nothing to draw.
            $chart = $block['chart'] !== null && $table['rows'] !== [] ? $section : null;

            $plans[] = [
                'name' => mb_substr($section->label(), 0, 31),
                'reportType' => 'Inventory Analytics Report – '.$section->label(),
                'subtitle' => $this->subtitle($section, $period, $request, $table, $chart !== null),
                'table' => $table,
                'chart' => $chart,
            ];
        }

        return $plans;
    }

    /**
     * What the sheet covers, plus the notes that apply to it.
     *
     * @param  SheetTable  $table
     */
    private function subtitle(ReportSection $section, ReportPeriod $period, ReportFilterRequest $request, array $table, bool $hasChart): string
    {
        $notes = [$section->isSnapshot()
            ? 'Snapshot as of '.today()->format('M j, Y').' (current stock, ignores the date range)'
            : 'Period: '.$period->label()];

        if ($section === ReportSection::Expiring) {
            $notes[] = 'Expiring within '.$request->expiringDays().' days';
        }

        // Without a chosen limit the export still stops at MAX_LIMIT rows.
        $limit = $request->limit() ?? (count($table['rows']) >= ReportFilterRequest::MAX_LIMIT ? ReportFilterRequest::MAX_LIMIT : null);

        if ($section->supportsLimit() && $limit !== null) {
            $notes[] = 'Limited to '.$limit.' rows'.(isset($table['totals']) ? ' (totals cover the rows shown)' : '');
        }

        $isBarChart = ! in_array($section, [ReportSection::Movement, ReportSection::StockHealth], true);

        if ($hasChart && $isBarChart && count($table['rows']) > self::CHART_BARS) {
            $notes[] = 'Chart shows the top '.self::CHART_BARS;
        }

        return implode(' · ', $notes);
    }

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     * @return SheetPlan
     */
    private function infoPlan(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy): array
    {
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
            ['Generated at', now()->format('M j, Y H:i'), self::TEXT],
            ['Timezone', (string) config('app.timezone'), self::TEXT],
            ['Snapshot sections', $snapshots->isEmpty() ? 'None' : $snapshots->implode(', ').' show current stock as of '.today()->format('M j, Y').' and ignore the date range.', self::TEXT],
        ];

        return [
            'name' => 'Report Info',
            'reportType' => 'Inventory Analytics Report',
            'subtitle' => 'Period: '.$period->label(),
            'table' => [
                'columns' => [
                    ['header' => 'Setting', 'format' => self::TEXT],
                    ['header' => 'Value', 'format' => self::TEXT, 'align' => Alignment::HORIZONTAL_LEFT, 'maxWidth' => 70],
                ],
                'rows' => array_map(fn (array $r): array => [$r[0], $r[1]], $rows),
                'formats' => array_map(fn (array $r): array => [1 => $r[2]], $rows),
            ],
            'chart' => null,
        ];
    }

    /**
     * @return SheetTable
     */
    private function tableFor(ReportSection $section, mixed $data): array
    {
        return match ($section) {
            ReportSection::Summary => $this->summaryTable(is_array($data) ? $data : []),
            ReportSection::Movement => $this->movementTable(is_array($data) ? $data : []),
            ReportSection::StockHealth => $this->stockHealthTable(is_array($data) ? $data : []),
            ReportSection::ReorderItems => $this->reorderTable($this->items($data)),
            ReportSection::ReceivingBySupplier => $this->supplierTable($this->items($data)),
            ReportSection::StockByLocation => $this->locationTable($this->items($data)),
            ReportSection::TopIssued => $this->topIssuedTable($this->items($data)),
            ReportSection::AdjustmentsByType => $this->adjustmentsTable($this->items($data)),
            ReportSection::RequisitionsByStatus => $this->requisitionsTable($this->items($data)),
            ReportSection::Expiring => $this->expiringTable($this->items($data)),
        };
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
        $percent = fn (mixed $value): ?float => $value === null ? null : (float) $value / 100;

        $metrics = [
            ['Stock value', $data['stock_value'] ?? 0, self::CURRENCY, null],
            ['Stock units', $data['stock_units'] ?? 0, self::INTEGER, null],
            ['Expired stock value', $data['expired_value'] ?? 0, self::CURRENCY, null],
            ['Units received', $data['received'] ?? 0, self::INTEGER, $percent($data['received_delta'] ?? null)],
            ['Units issued', $data['issued'] ?? 0, self::INTEGER, $percent($data['issued_delta'] ?? null)],
            ['Units adjusted', $data['adjusted'] ?? 0, self::INTEGER, null],
            ['Units adjusted in previous period', $data['adjusted_previous'] ?? 0, self::INTEGER, null],
            ['Items needing reorder', $data['needs_reorder'] ?? 0, self::INTEGER, null],
            ['Items out of stock', $data['out_of_stock'] ?? 0, self::INTEGER, null],
            ['Batches expiring within 30 days', $data['expiring_soon'] ?? 0, self::INTEGER, null],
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
     * @param  array<int|string, mixed>  $data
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
            'rows' => array_values(array_map(fn (mixed $r): array => [data_get($r, 'date'), data_get($r, 'received'), data_get($r, 'issued'), data_get($r, 'written_down')], $data)),
            'totals' => [1, 2, 3],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @return SheetTable
     */
    private function stockHealthTable(array $data): array
    {
        return [
            'columns' => [
                ['header' => 'Status', 'format' => self::TEXT],
                ['header' => 'Items', 'format' => self::INTEGER],
            ],
            'rows' => array_map(fn (StockStatus $status): array => [$status->label(), $data[$status->value] ?? 0], [StockStatus::Out, StockStatus::Critical, StockStatus::Reorder, StockStatus::Healthy]),
            'totals' => [1],
            'statusColumn' => 0,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $data
     * @return SheetTable
     */
    private function reorderTable(Collection $data): array
    {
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
            'rows' => array_values($data->map(fn (mixed $item): array => [
                data_get($item, 'item_code'),
                data_get($item, 'name'),
                ($health = data_get($item, 'health')) ? StockStatus::from((string) $health)->label() : null,
                (int) data_get($item, 'available_qty'),
                (int) data_get($item, 'minimum_stock'),
                (int) data_get($item, 'reorder_level'),
                (int) data_get($item, 'shortfall'),
                data_get($item, 'unit'),
                data_get($item, 'last_received_at'),
            ])->all()),
            'statusColumn' => 2,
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
            'rows' => array_values($data->map(fn (mixed $r): array => [data_get($r, 'supplier'), data_get($r, 'value'), data_get($r, 'units'), data_get($r, 'purchased_value'), data_get($r, 'donated_value'), data_get($r, 'deliveries')])->all()),
            'totals' => [1, 2, 3, 4, 5],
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
            'rows' => array_values($data->map(fn (mixed $r): array => [data_get($r, 'location'), data_get($r, 'value'), data_get($r, 'units')])->all()),
            'totals' => [1, 2],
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
            'rows' => array_values($data->map(fn (mixed $r): array => [data_get($r, 'item'), data_get($r, 'units')])->all()),
            'totals' => [1],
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
            'rows' => array_values($data->sortByDesc('count')->map(fn (mixed $r): array => [data_get($r, 'label'), data_get($r, 'count'), data_get($r, 'units')])->all()),
            'totals' => [1, 2],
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
            'rows' => array_values($data->sortByDesc('count')->map(fn (mixed $r): array => [data_get($r, 'label'), data_get($r, 'count')])->all()),
            'totals' => [1],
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
            'rows' => array_values($data->map(fn (mixed $r): array => [data_get($r, 'item_code'), data_get($r, 'item'), data_get($r, 'batch_number'), data_get($r, 'lot_number'), data_get($r, 'expiry_date'), data_get($r, 'days_left'), data_get($r, 'remaining_qty'), data_get($r, 'unit'), data_get($r, 'value')])->all()),
            // Quantities mix units, so only the value adds up.
            'totals' => [8],
            'scaleColumn' => 5,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Sheets and cells */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<int<0, max>, float>  $widths
     */
    private function setUpSheet(Worksheet $sheet, array $widths, bool $hasChart): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(self::ROW_HEIGHT);

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        // A chart sits beside the table, so it counts towards the printed width.
        $landscape = $hasChart || count($widths) > 6;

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
                if (($formats[$rowIndex][$index] ?? $column['format']) === self::TEXT && mb_strlen((string) ($values[$index] ?? '')) > $widths[$index] - 2) {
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

        $statusColours = [];

        foreach (StockStatus::cases() as $status) {
            $statusColours[$status->label()] = self::STATUS_COLOURS[$status->color()] ?? '111827';
        }

        foreach ($rows as $rowIndex => $values) {
            $row = self::HEADER_ROW + 1 + $rowIndex;
            $lines = 1;

            foreach ($columns as $index => $column) {
                $format = $formats[$rowIndex][$index] ?? $column['format'];
                $coordinate = Coordinate::stringFromColumnIndex($index + 1).$row;

                $this->cell($sheet, $coordinate, $values[$index] ?? null, $format);

                $style = ['alignment' => ['horizontal' => $alignments[$index], 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => $wraps[$index]]];

                if ($wraps[$index] && $format === self::TEXT) {
                    $lines = max($lines, (int) ceil(mb_strlen((string) ($values[$index] ?? '')) / ($widths[$index] - 2)));
                }

                if ($rowIndex % 2 === 1) {
                    $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F9FAFB']];
                }

                $statusColour = $index === $statusColumn ? ($statusColours[(string) ($values[$index] ?? '')] ?? null) : null;

                if ($statusColour !== null) {
                    $style['font'] = ['bold' => true, 'color' => ['rgb' => $statusColour]];
                }

                if ($format !== self::TEXT) {
                    $style['numberFormat'] = ['formatCode' => $format];
                }

                $sheet->getStyle($coordinate)->applyFromArray($style);
            }

            // 409 points is the tallest row Excel allows.
            $sheet->getRowDimension($row)->setRowHeight($lines === 1 ? self::ROW_HEIGHT : min(409, 15 * $lines + 5));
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

    /* ------------------------------------------------------------------ */
    /* Charts */
    /* ------------------------------------------------------------------ */

    /**
     * A native chart to the right of the table, reading that sheet's own cells.
     * The colours are the ones the PDF charts use.
     *
     * @param  SheetTable  $table
     */
    private function addChart(Worksheet $sheet, ReportSection $section, array $table): void
    {
        $rows = count($table['rows']);
        $isLine = $section === ReportSection::Movement;
        $isDoughnut = $section === ReportSection::StockHealth;
        $isBar = ! $isLine && ! $isDoughnut;

        $type = match (true) {
            $isLine => DataSeries::TYPE_LINECHART,
            $isDoughnut => DataSeries::TYPE_DONUTCHART,
            default => DataSeries::TYPE_BARCHART,
        };
        $points = $isBar ? min(self::CHART_BARS, $rows) : $rows;

        $reference = "'".str_replace("'", "''", $sheet->getTitle())."'!";
        $range = fn (string $column): string => $reference.'$'.$column.'$'.(self::HEADER_ROW + 1).':$'.$column.'$'.(self::HEADER_ROW + $points);

        $labels = [];
        $categories = [];
        $values = [];

        // Dates stay numbers, so the axis can format them.
        [$categoryType, $categoryFormat] = $isLine
            ? [DataSeriesValues::DATASERIES_TYPE_NUMBER, self::DATE]
            : [DataSeriesValues::DATASERIES_TYPE_STRING, null];

        // Column B holds the first (or only) series; the movement sheet has B to D.
        foreach ($isLine ? ['B' => 'emerald', 'C' => 'sky', 'D' => 'red'] : ['B' => $this->barTone($section)] as $letter => $tone) {
            $colour = $this->hex($tone);
            $fill = $this->pointColours($section, array_slice($table['rows'], 0, $points)) ?? $colour;

            // Line colours are read from the series label, bar and slice colours from the values.
            $labels[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $reference.'$'.$letter.'$'.self::HEADER_ROW, null, 1, [], null, $isLine ? $colour : null);
            $categories[] = new DataSeriesValues($categoryType, $range('A'), $categoryFormat, $points);
            $marker = $points <= self::MARKED_POINTS ? 'circle' : 'none';
            $series = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $range($letter), null, $points, [], $isLine ? $marker : null, $isLine ? null : $fill, 7);

            if ($isLine && $marker !== 'none') {
                $series->getMarkerFillColor()->setColorProperties($colour, null, ChartColor::EXCEL_COLOR_TYPE_RGB);
                $series->getMarkerBorderColor()->setColorProperties($colour, null, ChartColor::EXCEL_COLOR_TYPE_RGB);
            }

            $values[] = $series;
        }

        $dataSeries = new DataSeries(
            $type,
            match (true) {
                $isBar => DataSeries::GROUPING_CLUSTERED,
                $isLine => DataSeries::GROUPING_STANDARD,
                default => null,
            },
            array_keys($values),
            $labels,
            $categories,
            $values,
            $isBar ? DataSeries::DIRECTION_BAR : null,
        );

        $categoryAxis = new Axis;

        if ($isBar) {
            // First table row at the top.
            $categoryAxis->setAxisOrientation(Axis::ORIENTATION_REVERSED);
            // Small enough that Excel labels every bar instead of every other one.
            $categoryAxis->setAxisText((new AxisText)->setFont((new Font)->setSize(8)));
        } elseif ($isLine) {
            $span = CarbonImmutable::parse((string) $table['rows'][0][0])->diffInDays(CarbonImmutable::parse((string) $table['rows'][$rows - 1][0]));
            $categoryAxis->setAxisNumberProperties($span > 120 ? 'mmm yy' : 'mmm d', false);
        }

        $valueAxis = new Axis;

        if (in_array($section, [ReportSection::ReceivingBySupplier, ReportSection::StockByLocation], true)) {
            $valueAxis->setAxisNumberProperties(self::AXIS_CURRENCY, true);
        }

        $chart = new Chart(
            'chart-'.$section->value,
            new Title($this->clean($section->label())),
            $isBar ? null : new Legend($isLine ? Legend::POSITION_BOTTOM : Legend::POSITION_RIGHT),
            new PlotArea($isDoughnut ? (new Layout)->setShowVal(true) : null, [$dataSeries]),
            xAxis: $categoryAxis,
            yAxis: $valueAxis,
            majorGridlines: $isDoughnut ? null : new GridLines,
        );

        $left = count($table['columns']) + 2;
        $height = $isBar ? max(280, 16 * $points + 60) : 340;

        // Below the header row: anything on that row is reprinted on every page.
        $chart->setTopLeftPosition(Coordinate::stringFromColumnIndex($left).(self::HEADER_ROW + 1), 0, 4);
        $chart->setBottomRightPosition(Coordinate::stringFromColumnIndex($left + self::CHART_COLUMNS).$this->chartEndRow($sheet, $height));

        $sheet->addChart($chart);
    }

    /**
     * The row a chart ends above: tall enough for the wanted height, but never
     * past the first printed page. Wrapped rows are taller, so heights are added
     * up rather than rows counted.
     */
    private function chartEndRow(Worksheet $sheet, int $wanted): int
    {
        $heightOf = function (int $row) use ($sheet): float {
            $height = $sheet->getRowDimension($row)->getRowHeight();

            return $height > 0 ? $height : self::ROW_HEIGHT;
        };

        $available = self::PAGE_HEIGHT - array_sum(array_map($heightOf, range(1, self::HEADER_ROW)));
        $row = self::HEADER_ROW + 1;
        $used = 0.0;

        while ($used < $wanted && $used + $heightOf($row) <= $available) {
            $used += $heightOf($row);
            $row++;
        }

        return $row;
    }

    private function barTone(ReportSection $section): string
    {
        return match ($section) {
            ReportSection::ReceivingBySupplier => 'emerald',
            ReportSection::StockByLocation => 'violet',
            ReportSection::TopIssued => 'sky',
            default => 'zinc',
        };
    }

    /**
     * One colour per slice or bar, as in the PDF, or null for a single-colour series.
     *
     * @param  list<list<mixed>>  $rows
     * @return list<string>|null
     */
    private function pointColours(ReportSection $section, array $rows): ?array
    {
        $cases = match ($section) {
            ReportSection::StockHealth => StockStatus::cases(),
            ReportSection::AdjustmentsByType => AdjustmentType::cases(),
            ReportSection::RequisitionsByStatus => RequisitionStatus::cases(),
            default => null,
        };

        if ($cases === null) {
            return null;
        }

        $tones = [];

        foreach ($cases as $case) {
            $tones[$case->label()] = $case->color();
        }

        return array_map(fn (array $row): string => $this->hex($tones[(string) $row[0]] ?? 'zinc'), $rows);
    }

    private function hex(string $tone): string
    {
        return ltrim(ReportCharts::TONES[$tone] ?? ReportCharts::TONES['zinc'], '#');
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

        $sheet->getCell($coordinate)->setValueExplicit($value, DataType::TYPE_STRING);
    }

    /**
     * Drop invalid UTF-8 and the characters XML 1.0 forbids, which would
     * otherwise leave a workbook Excel cannot open.
     */
    private function clean(string $value): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', '', mb_scrub($value, 'UTF-8'));
    }

    private function cell(Worksheet $sheet, string $coordinate, mixed $value, string $format): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($format === self::DATE) {
            $date = $value instanceof \DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value);

            $sheet->getCell($coordinate)->setValueExplicit(Date::PHPToExcel($date->startOfDay()), DataType::TYPE_NUMERIC);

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
}

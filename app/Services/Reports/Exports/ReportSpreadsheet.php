<?php

namespace App\Services\Reports\Exports;

use App\Enums\AdjustmentType;
use App\Enums\ReportSection;
use App\Enums\RequisitionStatus;
use App\Enums\StockStatus;
use App\Http\Requests\ReportFilterRequest;
use App\Services\Exports\TableWorkbook;
use App\Services\Reports\Charts\ReportCharts;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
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
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The report workbook (written by TableWorkbook): a "Report Info" sheet, then
 * one sheet per section. Sheets where a sum means something end in a totals
 * row, and the sections the PDF charts also get a native Excel chart.
 *
 * @phpstan-import-type SheetTable from TableWorkbook
 *
 * @phpstan-type ReportSheet array{name: string, reportType: string, subtitle: string, table: SheetTable, chart: ?ReportSection}
 */
class ReportSpreadsheet
{
    private const CURRENCY = TableWorkbook::CURRENCY;

    private const INTEGER = TableWorkbook::INTEGER;

    private const DATE = TableWorkbook::DATE;

    private const PERCENT = TableWorkbook::PERCENT;

    private const TEXT = TableWorkbook::TEXT;

    private const HEADER_ROW = TableWorkbook::HEADER_ROW;

    private const ROW_HEIGHT = TableWorkbook::ROW_HEIGHT;

    /** Bar charts draw the first rows only; their tables are sorted biggest first. */
    private const CHART_BARS = 25;

    /** How many default-width columns a chart spans. */
    private const CHART_COLUMNS = 10;

    /** Printable height of a landscape A4 page, in points, with TableWorkbook's margins. */
    private const PAGE_HEIGHT = 500;

    /** Line series with this many points or fewer show them; one point has no line. */
    private const MARKED_POINTS = 12;

    /** Value-axis labels for peso charts: short enough not to run together. */
    private const AXIS_CURRENCY = '[>=1000000]"₱"#,##0.0,,"M";[>=1000]"₱"#,##0.0,"K";"₱"#,##0';

    public function __construct(private TableWorkbook $workbook = new TableWorkbook) {}

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function download(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy, string $filename): StreamedResponse
    {
        return $this->workbook->download(fn (): string => $this->build($period, $blocks, $request, $generatedBy), $filename);
    }

    /**
     * Write the workbook to a temporary file and return its path.
     *
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function build(ReportPeriod $period, array $blocks, ReportFilterRequest $request, string $generatedBy): string
    {
        $plans = $this->plans($period, $blocks, $request, $generatedBy);

        return $this->workbook->build(
            ['title' => 'Inventory Analytics Report', 'subject' => $period->label(), 'creator' => $generatedBy],
            // A chart sits beside the table, so it counts towards the printed width.
            array_map(fn (array $plan): array => [...$plan, 'landscape' => $plan['chart'] !== null || count($plan['table']['columns']) > 6], $plans),
            function (Worksheet $sheet, int $index) use ($plans): void {
                if ($plans[$index]['chart'] !== null) {
                    $this->addChart($sheet, $plans[$index]['chart'], $plans[$index]['table']);
                }
            },
        );
    }

    /* ------------------------------------------------------------------ */
    /* Plans */
    /* ------------------------------------------------------------------ */

    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     * @return list<ReportSheet>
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
     * @return ReportSheet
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
            new Title($this->workbook->clean($section->label())),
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
     * @return Collection<int, mixed>
     */
    private function items(mixed $data): Collection
    {
        return collect(is_iterable($data) ? iterator_to_array($data, false) : []);
    }
}

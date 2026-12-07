<?php

namespace App\Services\Reports\Exports;

use App\Enums\ReportSection;
use App\Enums\StockStatus;
use App\Http\Requests\ReportFilterRequest;
use App\Services\Reports\ReportPeriod;
use App\Support\PropertySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderStyle;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Properties;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Writes the report workbook with OpenSpout: a "Report Info" sheet, then one
 * sheet per section. Every sheet has the entity header (rows 1-3), a styled
 * table header in row 5 with an autofilter, and real number, currency, percent
 * and date cells.
 *
 * All text goes in as explicit string cells (never through Cell::fromValue(),
 * which turns text starting with "=" into a formula), so item or supplier names
 * can never run as formulas.
 *
 * @phpstan-type Column array{header: string, format: non-empty-string}
 * @phpstan-type SheetTable array{columns: non-empty-list<Column>, rows: list<list<mixed>>, formats?: list<array<int, non-empty-string>>}
 * @phpstan-type SheetPlan array{name: string, reportType: string, subtitle: string, table: SheetTable}
 */
class ReportSpreadsheet
{
    private const CURRENCY = '"₱"#,##0.00';

    private const INTEGER = '#,##0';

    private const DATE = 'mmm d, yyyy';

    private const PERCENT = '0.0%';

    private const TEXT = '@';

    /** The table header row; rows 1-3 are the title block and row 4 is empty. */
    private const HEADER_ROW = 5;

    private const MIN_WIDTH = 10;

    private const MAX_WIDTH = 45;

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

        $options = new Options(
            FALLBACK_STYLE: new Style(fontSize: 11, fontName: 'Calibri'),
            DEFAULT_ROW_HEIGHT: 20,
            pageSetup: new PageSetup(PageOrientation::PORTRAIT, PaperSize::A4, fitToHeight: 0, fitToWidth: 1),
            headerFooter: new HeaderFooter(oddFooter: '&amp;L&amp;A&amp;RPage &amp;P of &amp;N'),
            properties: new Properties(
                title: 'Inventory Analytics Report',
                subject: $period->label(),
                application: config('app.name'),
                creator: $generatedBy,
                lastModifiedBy: $generatedBy,
            ),
        );

        foreach ($this->columnWidths($plans) as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }

        foreach ($plans as $sheetIndex => $plan) {
            $last = max(count($plan['table']['columns']), 4) - 1;

            foreach ([1, 2, 3] as $row) {
                $options->mergeCells(0, $row, $last, $row, $sheetIndex);
            }
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'report-');

        $writer = new Writer($options);
        $writer->openToFile($path);

        foreach ($plans as $sheetIndex => $plan) {
            $sheet = $sheetIndex === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($plan['name']);
            $sheet->setSheetView(new SheetView(showGridLines: false, tabSelected: $sheetIndex === 0, freezeRow: self::HEADER_ROW + 1));

            $table = $plan['table'];

            if ($table['rows'] !== []) {
                $sheet->setAutoFilter(new AutoFilter(0, self::HEADER_ROW, count($table['columns']) - 1, self::HEADER_ROW + count($table['rows'])));
            }

            $writer->addRows($this->rows($entity, $plan));
        }

        $writer->close();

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

            $plans[] = [
                'name' => mb_substr($section->label(), 0, 31),
                'reportType' => 'Inventory Analytics Report – '.$section->label(),
                'subtitle' => $section->isSnapshot()
                    ? 'Snapshot as of '.today()->toDateString().' (current stock, ignores the date range)'
                    : 'Period: '.$period->label(),
                'table' => $this->tableFor($section, $block['data']),
            ];
        }

        return $plans;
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
            ['Generated at', now()->format('Y-m-d H:i:s'), self::TEXT],
            ['Timezone', (string) config('app.timezone'), self::TEXT],
            ['Snapshot sections', $snapshots->isEmpty() ? 'None' : $snapshots->implode(', ').' show current stock as of '.today()->toDateString().' and ignore the date range.', self::TEXT],
        ];

        return [
            'name' => 'Report Info',
            'reportType' => 'Inventory Analytics Report',
            'subtitle' => 'Period: '.$period->label(),
            'table' => [
                'columns' => [
                    ['header' => 'Setting', 'format' => self::TEXT],
                    ['header' => 'Value', 'format' => self::TEXT],
                ],
                'rows' => array_map(fn (array $r): array => [$r[0], $r[1]], $rows),
                'formats' => array_map(fn (array $r): array => [1 => $r[2]], $rows),
            ],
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
            'rows' => [
                ['Out of stock', $data['out'] ?? 0],
                ['Critical', $data['critical'] ?? 0],
                ['Reorder', $data['reorder'] ?? 0],
                ['Healthy', $data['healthy'] ?? 0],
            ],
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
            'rows' => array_values($data->map(fn (mixed $r): array => [data_get($r, 'label'), data_get($r, 'count'), data_get($r, 'units')])->all()),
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
            'rows' => array_values($data->map(fn (mixed $r): array => [data_get($r, 'label'), data_get($r, 'count')])->all()),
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
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Rows and cells */
    /* ------------------------------------------------------------------ */

    /**
     * @param  SheetPlan  $plan
     * @return list<Row>
     */
    private function rows(string $entity, array $plan): array
    {
        $columns = $plan['table']['columns'];
        $formats = $plan['table']['formats'] ?? [];

        $rows = [
            new Row([$this->text($entity, new Style(fontBold: true, fontSize: 14, fontColor: '111827', cellVerticalAlignment: CellVerticalAlignment::CENTER))], 26),
            new Row([$this->text($plan['reportType'], new Style(fontBold: true, fontSize: 12, fontColor: '374151', cellVerticalAlignment: CellVerticalAlignment::CENTER))], 22),
            new Row([$this->text($plan['subtitle'], new Style(fontSize: 10, fontColor: '6B7280', cellVerticalAlignment: CellVerticalAlignment::CENTER))], 20),
            new Row([new EmptyCell(null)], 10),
        ];

        $headerBorder = new Border(new BorderPart(BorderName::BOTTOM, '9CA3AF', BorderWidth::THIN, BorderStyle::SOLID));
        $headerCells = [];

        foreach ($columns as $index => $column) {
            $headerCells[$index] = $this->text($column['header'], new Style(
                fontBold: true,
                fontColor: '111827',
                cellAlignment: $this->isNumeric($column['format'], $formats, $index) ? CellAlignment::RIGHT : CellAlignment::LEFT,
                cellVerticalAlignment: CellVerticalAlignment::CENTER,
                border: $headerBorder,
                backgroundColor: 'E5E7EB',
            ));
        }

        $rows[] = new Row($headerCells, 28);

        foreach ($plan['table']['rows'] as $rowIndex => $values) {
            $cells = [];
            $band = $rowIndex % 2 === 1 ? 'F9FAFB' : null;

            foreach ($columns as $index => $column) {
                $format = $formats[$rowIndex][$index] ?? $column['format'];
                $style = new Style(
                    cellAlignment: $this->isNumeric($column['format'], $formats, $index) ? CellAlignment::RIGHT : CellAlignment::LEFT,
                    cellVerticalAlignment: CellVerticalAlignment::CENTER,
                    backgroundColor: $band,
                    format: $format === self::TEXT ? null : $format,
                );
                $cells[$index] = $this->cell($values[$index] ?? null, $format, $style);
            }

            $rows[] = new Row($cells);
        }

        return $rows;
    }

    /**
     * Text is always an explicit string cell, so it can never be a formula.
     * Text that starts with = + - @ or a tab / carriage return also gets a
     * leading apostrophe, so it stays inert if the sheet is re-exported to CSV.
     */
    private function text(string $value, ?Style $style = null): StringCell
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'".$value;
        }

        return new StringCell($value, $style);
    }

    private function cell(mixed $value, string $format, Style $style): Cell
    {
        if ($value === null || $value === '') {
            return new EmptyCell(null, $style);
        }

        if ($format === self::DATE) {
            $date = $value instanceof \DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value);

            return new DateTimeCell($date->startOfDay(), $style);
        }

        if (is_int($value) || is_float($value)) {
            return new NumericCell($value, $style);
        }

        return $this->text((string) $value, $style);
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
     * Column widths from content, clamped. OpenSpout widths are workbook-wide,
     * so each column takes the widest need across all sheets.
     *
     * @param  list<SheetPlan>  $plans
     * @return array<int<0, max>, float>
     */
    private function columnWidths(array $plans): array
    {
        $widths = [];

        foreach ($plans as $plan) {
            $formats = $plan['table']['formats'] ?? [];

            foreach ($plan['table']['columns'] as $index => $column) {
                $widths[$index] = max($widths[$index] ?? 0, mb_strlen($column['header']) + 4);

                foreach ($plan['table']['rows'] as $rowIndex => $row) {
                    $widths[$index] = max($widths[$index], $this->displayLength($row[$index] ?? null, $formats[$rowIndex][$index] ?? $column['format']));
                }
            }
        }

        return array_map(fn (int $width): float => (float) max(self::MIN_WIDTH, min(self::MAX_WIDTH, $width + 2)), $widths);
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

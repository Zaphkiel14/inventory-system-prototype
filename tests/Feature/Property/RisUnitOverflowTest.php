<?php

use App\Enums\PaperSize;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\IssuedPropertyUnits;
use App\Models\Requisitions;
use App\Models\StockIssuanceBatches;
use App\Models\StockIssuanceItems;
use App\Models\StockIssuances;
use App\Services\Property\RisDocument;
use App\Services\Property\RisPanelSplitter;
use App\Support\PropertySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Frame;

/*
 * A line with more issued units than one fixed-height panel can show continues
 * on further panels, so no serial is cut off the printed RIS.
 */

/**
 * A splitter line with units whose brand/model/serial sub-line wraps.
 *
 * @return array<string, mixed>
 */
function risUnitLine(int $unitCount, string $stockNo = 'EQP-0001', string $serialPrefix = 'SER'): array
{
    return [
        'stock_no' => $stockNo, 'unit' => 'unit', 'description' => 'Patient monitor', 'quantity' => max(1, $unitCount),
        'stock_available' => 'Yes', 'issue_qty' => $unitCount, 'remarks' => null,
        'units' => $unitCount === 0 ? [] : array_map(fn (int $number) => [
            'brand' => 'Philips Healthcare', 'model' => 'IntelliVue MX450', 'serial_number' => sprintf('%s-%03d', $serialPrefix, $number),
        ], range(1, $unitCount)),
    ];
}

/**
 * The panel rows in print order.
 *
 * @param  list<array<string, mixed>>  $panels
 * @return list<array<string, mixed>>
 */
function risPanelRows(array $panels): array
{
    return array_merge(...array_column($panels, 'lines'));
}

/**
 * An issued RIS whose first line released the given number of property units,
 * followed by an ordinary line.
 */
function risWithIssuedUnits(int $unitCount, ?string $risNumber = null): Requisitions
{
    $property = InventoryItems::factory()->property()->create(['name' => 'Patient monitor']);
    $requisition = Requisitions::factory()->issued()
        ->withLine($property, $unitCount)
        ->withLine(InventoryItems::factory()->create(['name' => 'Bond paper']), 2)
        // Fixed signatory names: a faker name can wrap in its column and change the page count.
        ->create(['ris_number' => $risNumber, 'requester_name' => 'Jane Cruz']);
    $line = $requisition->items()->orderBy('id')->firstOrFail();
    $line->update(['issue_remarks' => 'Handle with care']);

    $issuance = StockIssuances::factory()->for($requisition, 'requisition')
        ->create(['released_by' => 'Sam Lee', 'received_by' => 'Juan Ong']);
    $issuanceItem = StockIssuanceItems::create([
        'stock_issuance_id' => $issuance->id,
        'requisition_item_id' => $line->id,
        'released_qty' => $unitCount,
    ]);
    $draw = StockIssuanceBatches::create([
        'stock_issuance_item_id' => $issuanceItem->id,
        'batch_id' => InventoryBatches::factory()->create(['inventory_item_id' => $property->id])->id,
        'quantity' => $unitCount,
    ]);

    foreach (range(1, $unitCount) as $number) {
        IssuedPropertyUnits::factory()->create([
            'inventory_item_id' => $property->id,
            'stock_issuance_batch_id' => $draw->id,
            'brand' => 'Philips Healthcare',
            'model' => 'IntelliVue MX450',
            'serial_number' => sprintf('SER-%03d', $number),
        ]);
    }

    return $requisition->fresh();
}

/**
 * The text of the cells of every item row (blank ruled rows excluded), per panel in print order.
 *
 * @return list<list<string>>
 */
function risPrintedRows(string $html): array
{
    $previous = libxml_use_internal_errors(true);
    $dom = new DOMDocument;
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($dom);
    $rows = [];

    foreach ($xpath->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' ris-rows ')]//tr[not(contains(@class, 'ris-blank-row'))]") as $row) {
        $rows[] = array_map(
            fn (DOMNode $cell) => trim(preg_replace('/\s+/u', ' ', $cell->textContent)),
            iterator_to_array($xpath->query('./td', $row)),
        );
    }

    return $rows;
}

/**
 * The height dompdf gives each panel's table of rows, in pt. Anything beyond
 * the panel's item area is clipped off the page.
 *
 * @param  array<string, mixed>  $document
 * @return list<float>
 */
function risRenderedRowTableHeights(array $document): array
{
    $pdf = Pdf::loadView('pdf.ris', $document)->setPaper($document['paper_size'], 'landscape');
    $heights = [];

    $pdf->getDomPDF()->setCallbacks([[
        'event' => 'begin_frame',
        'f' => function (Frame $frame) use (&$heights): void {
            $node = $frame->get_node();

            if ($node instanceof DOMElement && $node->tagName === 'table' && str_contains($node->getAttribute('class'), 'ris-rows')) {
                $heights[] = (float) $frame->get_margin_height();
            }
        },
    ]]);
    $pdf->render();

    return $heights;
}

it('keeps every unit exactly once and every panel inside the item area', function (PaperSize $paperSize) {
    $area = RisPanelSplitter::itemAreaHeight($paperSize);
    $width = RisPanelSplitter::panelWidth($paperSize);

    // Every count up to several panels' worth, so each boundary position is hit.
    foreach (range(1, 60) as $unitCount) {
        $lines = [risUnitLine(0, 'OFF-0001'), risUnitLine($unitCount), risUnitLine(0, 'OFF-0002')];

        $panels = RisPanelSplitter::split($lines, $paperSize, $area);
        $rows = risPanelRows($panels);
        $firstChunks = array_values(array_filter($rows, fn (array $row) => ! ($row['continued'] ?? false)));

        expect(array_merge(...array_column($rows, 'units')))->toBe($lines[1]['units'], "{$unitCount} units")
            // Each requisition line starts exactly once, in order.
            ->and(array_column($firstChunks, 'stock_no'))->toBe(['OFF-0001', 'EQP-0001', 'OFF-0002'], "{$unitCount} units")
            ->and(array_column($panels, 'number'))->toBe(range(1, count($panels)))
            ->and(array_unique(array_column($panels, 'count')))->toBe([count($panels)])
            ->and(array_column($panels, 'is_last'))->toBe([...array_fill(0, count($panels) - 1, false), true]);

        foreach ($panels as $panel) {
            $used = array_sum(array_map(fn (array $row) => RisPanelSplitter::lineHeight($row, $width), $panel['lines']));
            // The last panel also needs the NOTHING FOLLOWS row.
            $needed = $used + ($panel['is_last'] ? RisPanelSplitter::ROW_HEIGHT_PT : 0);

            expect($panel['lines'])->not->toBeEmpty()
                ->and($needed)->toBeLessThanOrEqual($area, "{$unitCount} units, panel {$panel['number']}")
                ->and($used + $panel['blank_rows'] * RisPanelSplitter::ROW_HEIGHT_PT + $panel['filler_pt'])->toBe($area);
        }

        expect(end($panels)['blank_rows'])->toBeGreaterThanOrEqual(1);
    }
})->with([
    'A4' => [PaperSize::A4],
    'Letter' => [PaperSize::Letter],
]);

it('still places every unit once when the item area is smaller than a single unit row', function () {
    $line = risUnitLine(5);

    $panels = RisPanelSplitter::split([$line], PaperSize::A4, RisPanelSplitter::ROW_HEIGHT_PT);

    expect(array_merge(...array_column(risPanelRows($panels), 'units')))->toBe($line['units'])
        ->and(end($panels))->toMatchArray(['is_last' => true]);
});

it('leaves lines that fit a panel whole', function () {
    $lines = [risUnitLine(0, 'OFF-0001'), risUnitLine(3), risUnitLine(0, 'OFF-0002')];

    $panels = RisPanelSplitter::split($lines, PaperSize::A4, RisPanelSplitter::itemAreaHeight(PaperSize::A4));

    expect($panels)->toHaveCount(1)
        ->and(array_map(fn (array $row) => $row['units'], $panels[0]['lines']))->toBe(array_column($lines, 'units'))
        ->and(array_filter(array_column($panels[0]['lines'], 'continued')))->toBe([]);
});

it('prints every serial once, the quantities only on the first part, and NOTHING FOLLOWS at the end', function (int $unitCount) {
    $document = RisDocument::for(risWithIssuedUnits($unitCount, '26120001'));
    $panelCount = count($document['panels']);

    $html = view('pdf.ris', $document)->render();
    $rows = risPrintedRows($html);
    $monitorRows = array_values(array_filter($rows, fn (array $cells) => str_contains($cells[2], 'Patient monitor')));
    $continuations = array_slice($monitorRows, 1);

    expect($panelCount)->toBeGreaterThan(1)
        ->and($continuations)->not->toBeEmpty();

    foreach (range(1, $unitCount) as $number) {
        expect(substr_count($html, sprintf('SER-%03d', $number)))->toBe(1, sprintf('SER-%03d', $number));
    }

    // Cells: 3 quantity, 4 yes, 5 no, 6 issue quantity, 7 remarks.
    expect(array_slice($monitorRows[0], 3))->toBe([(string) $unitCount, '✓', '', (string) $unitCount, 'Handle with care'])
        ->and($monitorRows[0][2])->not->toContain('(continued)');

    // Cells 0 and 1: Stock No. and Unit, which a continuation repeats.
    $identity = array_slice($monitorRows[0], 0, 2);
    expect($identity)->each->not->toBeEmpty();

    foreach ($continuations as $cells) {
        expect($cells[2])->toContain('Patient monitor')->toContain('(continued)')
            ->and(array_slice($cells, 0, 2))->toBe($identity)
            ->and(array_slice($cells, 3))->toBe(['', '', '', '', '']);
    }

    expect(substr_count($html, '*** NOTHING FOLLOWS ***'))->toBe(1)
        // After the last panel's header, so it is on the last panel.
        ->and(strpos($html, '*** NOTHING FOLLOWS ***'))->toBeGreaterThan(strrpos($html, 'REQUISITION AND ISSUE SLIP'))
        ->and(substr_count($html, 'REQUISITION AND ISSUE SLIP'))->toBe($panelCount);

    foreach (range(1, $panelCount) as $page) {
        expect($html)->toContain("Page {$page} of {$panelCount}");
    }
})->with([
    'the reported case of 16 units' => [16],
    'units over more than two panels' => [45],
]);

it('renders no panel taller than its item area, so no unit is clipped', function (PaperSize $paperSize, int $unitCount) {
    PropertySettings::setPaperSize($paperSize);
    $document = RisDocument::for(risWithIssuedUnits($unitCount));

    $heights = risRenderedRowTableHeights($document);

    expect($heights)->toHaveCount(count($document['panels']))
        ->and(max($heights))->toBeLessThanOrEqual($document['item_area_pt'] + 0.5);

    $pdf = Pdf::loadView('pdf.ris', $document)->setPaper($paperSize->value, 'landscape')->output();

    expect(preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $pdf))->toBe((int) ceil(count($document['panels']) / 2));
})->with([
    'A4' => [PaperSize::A4],
    'Letter' => [PaperSize::Letter],
])->with([
    '16 units' => [16],
    '45 units' => [45],
]);

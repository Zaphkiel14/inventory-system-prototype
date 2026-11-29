@php
    $quantity = fn ($value): string => $value === null || $value === '' ? '' : (is_numeric($value) ? number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2) : (string) $value);

    /*
     * Height of each panel's item area, in pt (RisDocument's item_area_pt, the splitter's row budget).
     * Fixed so the footers of the left and right halves line up whatever the row count; the splitter
     * fills it with item rows and ruled blank rows (15pt + 9pt per extra line).
     */
    $bodyHeight = $item_area_pt;

    /* Column widths in %, shared by the headings, the item rows and the ruling behind them (they must match). */
    $columns = ['stock' => 10, 'unit' => 7, 'description' => 37, 'quantity' => 8, 'yes' => 5, 'no' => 5, 'issue' => 8, 'remarks' => 20];

    $sheets = array_chunk($panels, 2);
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Requisition and Issue Slip {{ $ris_number }}</title>
@include('pdf.partials.property-form-styles')
<style>
    /*
     * RIS-only. RisDocument splits the lines into panels (one full RIS page each) and the controller prints
     * on a landscape sheet, so each sheet holds two panels side by side (table.ris-sheet, two fixed 50% cells):
     * panel 1 on the left, 2 on the right, 3 on the next sheet's left, and so on. An odd last panel leaves the
     * right half blank. Every panel repeats the whole form; only the item rows change:
     *   table.ris-top    Appendix 63 letterhead (both logos, form box) and Fund Cluster
     *   table.ris-meta   Division/RC Code, Office/RIS No. (colspan 3 / 5 so the divider meets the
     *                    Description|Quantity line), then the column-group and column headings
     *   div.ris-body     fixed-height item area: the panel's item rows, then `blank_rows` ruled empty rows
     *                    that fill it to the bottom; on the last panel the first blank row's Description
     *                    cell reads NOTHING FOLLOWS. The last row is padded by the space left under whole rows,
     *                    and table.ris-rules (an empty full-height copy of the columns behind the rows) keeps
     *                    the column lines running if wrapped text came out shorter than the splitter estimated
     *   table.ris-foot   Purpose and a thin decorative spacer row
     *   div.ris-sign     the shared signature block, a sibling table so its edges line up with the rows
     *   div.ris-page     "Page x of y", counting panels
     * The server paginates, so nothing here relies on dompdf breaking or repeating table headers.
     */
    @page { margin: 18pt 20pt; }
    body { font-size: 7pt; }

    table.ris-sheet { table-layout: fixed; }
    table.ris-sheet td.ris-half { width: 50%; padding: 0; vertical-align: top; }
    table.ris-sheet td.ris-half-left { padding-right: 9pt; }
    table.ris-sheet td.ris-half-right { padding-left: 9pt; }
    .ris-sheet-break { page-break-after: always; }

    .ris-panel .appendix { font-size: 7.5pt; margin-bottom: 1pt; }
    .ris-panel table.grid { margin-top: 0; table-layout: fixed; }
    .ris-panel table.grid th, .ris-panel table.grid td { padding: 1.5pt 2.5pt; }
    .ris-panel table.grid th { font-size: 5pt; padding: 1.5pt 0.5pt; }

    table.ris-top td { border: 1px solid #000; padding: 2pt 3pt; vertical-align: middle; }

    /*
     * Letterhead: one table, left logo | heading | right logo + form box. Its first row holds only the title,
     * in the heading column, so the title shares the entity name's centre whatever the column widths.
     */
    table.ris-top td.ris-head-cell { padding: 3pt 4pt 3pt 4pt; }
    table.ris-head td { border: none; padding: 0; vertical-align: middle; }
    table.ris-head td.ris-logo { width: 15%; padding-left: 16pt;}
    table.ris-head td.ris-logo-right { width: 13%; text-align: right; padding-right: 5pt; }
    table.ris-head td.ris-formbox-cell { width: 10%; }
    .ris-logo-img { height: 41pt; width: auto; }
    .ris-heading { text-align: center; }
    /*
     * The title is wider than the heading column. A zero-width block centred in the column keeps the title from
     * widening it, and dompdf centres the overflowing nowrap line on that point, so both sides overflow equally.
     */
    .ris-title { width: 0; margin: 0 auto; white-space: nowrap; font-size: 14pt; font-weight: bold; letter-spacing: 0.4pt; line-height: 1.5; }
    .ris-entity { margin-top: -2pt; font-size: 10pt; font-weight: bold; text-transform: uppercase; line-height: 1.2;}
    .ris-entity span { border-bottom: 1px solid #000; padding: 0 6pt 1pt 6pt; }
    .ris-caption { margin-top: 1pt; font-size: 5.5pt; font-style: italic; }
    .ris-formbox { border: 1px solid #000; padding: 0.5pt 1pt; text-align: left; font-size: 5pt; line-height: 1; }
    table.ris-top td.ris-head-cell { border-bottom: none; }
    table.ris-top td.ris-fund { border-top: none; border-bottom: none; }
    table.ris-top table.ris-fund-row td { border: none; padding: 0; height: 10pt; vertical-align: bottom; }
    table.ris-top table.ris-fund-row td.ris-fund-spacer { width: 60%; }
    table.ris-top table.ris-fund-row td.ris-fund-block { width: 40%; }
    table.ris-top table.ris-fund-row td.ris-fund-label { width: 50pt; white-space: nowrap; }
    table.ris-top table.ris-fund-row td.ris-fund-fill { border-bottom: 1px solid #000; padding: 0 2pt; white-space: nowrap; overflow: hidden; }

    /* Division/Office rows, column groups */
    table.grid tr.ris-sizer td { height: 0; padding: 0; border: none; font-size: 0; line-height: 0; }
    table.grid td.ris-meta-cell { text-align: left; vertical-align: middle; height: 10pt; }
    .group { font-style: italic; font-size: 6.5pt; }

    /*
     * Item area: item rows, then ruled blank rows down to the bottom. Every text line is 9pt and a
     * one-line row is 15pt (RisPanelSplitter's ROW_HEIGHT_PT, plus 9pt per extra line).
     */
    .ris-body { position: relative; overflow: hidden; }
    .ris-panel table.ris-rules { position: absolute; top: 0; left: 0; }
    .ris-panel table.ris-rules td { border-top: none; padding: 0; }
    .ris-panel table.ris-rows { position: relative; }
    .ris-panel table.ris-rows tr:first-child td { border-top: none; }
    .ris-panel table.ris-rows td { padding-top: 2.625pt; padding-bottom: 2.625pt; height: 9pt; line-height: 7.03125pt; vertical-align: middle; }
    table.ris-rows .item, table.ris-rows .unit-line { line-height: 7.03125pt; margin-top: 0; }
    .tick { font-size: 7.5pt; }
    table.ris-rows td.ris-code { font-size: 6.5pt; }
    .unit-line { font-size: 5.5pt; }
    table.ris-rows td.nothing { text-align: center; font-weight: bold; font-size: 6pt; letter-spacing: 0.5pt; white-space: nowrap; }

    /* Footer: Purpose, then the signatures nested in a full-width cell (no border of their own, no top line) */
    table.grid td.ris-purpose { height: 18pt; border-top: none; }
    table.grid td.ris-spacer { height: 2pt; padding: 0; font-size: 0; line-height: 0; border-top: none; }
    /* Signatures: same type, line height and padding as the item rows; no top line (the spacer row's bottom is it) */
    .ris-sign table.sign td { padding: 2.625pt 2.5pt; height: 9pt; font-size: 7pt; line-height: 7.03125pt; vertical-align: middle; }
    .ris-sign table.sign-shared td.sig { height: 18pt; vertical-align: top; }
    .ris-sign table.sign tr:first-child td { border-top: none; }
    /* The empty top-left cell and "Signature:" read as one label cell: no line between them */
    .ris-sign table.sign-shared tr:first-child td.row-head { border-bottom-style: hidden; }

    .ris-page { text-align: right; font-size: 6.5pt; color: #555; margin-top: 2pt; }
</style>
</head>
<body>
    @foreach ($sheets as $sheet)
        <table class="ris-sheet{{ $loop->last ? '' : ' ris-sheet-break' }}">
            <tr>
                @foreach ([0, 1] as $side)
                    <td class="ris-half {{ $side === 0 ? 'ris-half-left' : 'ris-half-right' }}">
                        @php $panel = $sheet[$side] ?? null; @endphp
                        @if ($panel !== null)
                            <div class="ris-panel">
                                <div class="appendix">Appendix 63</div>

                                <table class="ris-top">
                                    <tr>
                                        <td class="ris-head-cell">
                                            <table class="ris-head">
                                                <tr>
                                                    <td class="ris-logo"></td>
                                                    <td class="ris-heading"><div class="ris-title">REQUISITION AND ISSUE SLIP</div></td>
                                                    <td class="ris-logo-right"></td>
                                                    <td class="ris-formbox-cell"></td>
                                                </tr>
                                                <tr>
                                                    <td class="ris-logo">
                                                        @if (filled($logo_left ?? null))
                                                            <img src="{{ $logo_left }}" alt="" class="ris-logo-img">
                                                        @endif
                                                    </td>
                                                    <td class="ris-heading">
                                                        <div class="ris-entity"><span>{{ $entity_name }}</span></div>
                                                        <div class="ris-caption">Entity Name</div>
                                                    </td>
                                                    <td class="ris-logo-right">
                                                        @if (filled($logo_right ?? null))
                                                            <img src="{{ $logo_right }}" alt="" class="ris-logo-img">
                                                        @endif
                                                    </td>
                                                    <td class="ris-formbox-cell">
                                                        <div class="ris-formbox">RIS<br>Rev 1<br>03 Feb, 2016</div>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="ris-fund">
                                            {{-- Fixed 40% block on the right: label, then an underline running to the edge (span widths aren't reliable in dompdf) --}}
                                            <table class="ris-fund-row">
                                                <tr>
                                                    <td class="ris-fund-spacer"></td>
                                                    <td class="ris-fund-block">
                                                        <table class="ris-fund-field">
                                                            <tr>
                                                                <td class="ris-fund-label">Fund Cluster:</td>
                                                                <td class="ris-fund-fill">{{ $fund_cluster }}</td>
                                                            </tr>
                                                        </table>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                </table>

                                <table class="grid ris-meta">
                                    {{-- dompdf sizes columns from the first row, so this empty row fixes the widths before the colspans --}}
                                    <tr class="ris-sizer">
                                        @foreach ($columns as $width)
                                            <td style="width: {{ $width }}%;"></td>
                                        @endforeach
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="ris-meta-cell">
                                            Division: <span class="fill">{{ $division }}</span>
                                        </td>
                                        <td colspan="5" class="ris-meta-cell">
                                            Responsibility Center Code: <span class="fill">{{ $rc_code }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="ris-meta-cell">
                                            Office: <span class="fill">{{ $office }}</span>
                                        </td>
                                        <td colspan="5" class="ris-meta-cell">
                                            RIS No.: <span class="fill">{{ $ris_number }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th colspan="4" class="group">Requisition</th>
                                        <th colspan="2" class="group">Stock Available?</th>
                                        <th colspan="2" class="group">Issue</th>
                                    </tr>
                                    <tr>
                                        <th style="width: {{ $columns['stock'] }}%;">Stock No.</th>
                                        <th style="width: {{ $columns['unit'] }}%;">Unit</th>
                                        <th style="width: {{ $columns['description'] }}%;">Description</th>
                                        <th style="width: {{ $columns['quantity'] }}%;">Quantity</th>
                                        <th style="width: {{ $columns['yes'] }}%;">Yes</th>
                                        <th style="width: {{ $columns['no'] }}%;">No</th>
                                        <th style="width: {{ $columns['issue'] }}%;">Quantity</th>
                                        <th style="width: {{ $columns['remarks'] }}%;">Remarks</th>
                                    </tr>
                                </table>

                                @php
                                    /*
                                     * The splitter fills the box in whole 15pt rows; filler_pt is the space left under the
                                     * last one. Pad the panel's last row by that much so the ruling runs down to the footer.
                                     */
                                    $filler = (float) ($panel['filler_pt'] ?? 0);
                                    $cell = fn (string $column, bool $fillRow): string => 'width: '.$columns[$column].'%;'
                                        .($fillRow && $filler > 0 ? ' padding-bottom: '.(2.625 + $filler).'pt;' : '');
                                @endphp
                                <div class="ris-body" style="height: {{ $bodyHeight }}pt;">
                                    {{-- Column ruling behind the rows; it shows only where wrapped text came out shorter than the splitter estimated --}}
                                    <table class="grid ris-rules">
                                        <tr>
                                            @foreach ($columns as $width)
                                                <td style="width: {{ $width }}%; height: {{ $bodyHeight }}pt;"></td>
                                            @endforeach
                                        </tr>
                                    </table>
                                    <table class="grid ris-rows">
                                        @foreach ($panel['lines'] as $line)
                                            @php
                                                $available = $line['stock_available'] ?? null;
                                                $units = $line['units'] ?? [];
                                                $fillRow = $loop->last && ($panel['blank_rows'] ?? 0) === 0;
                                            @endphp
                                            <tr>
                                                <td class="c ris-code" style="{{ $cell('stock', $fillRow) }}">{{ $line['stock_no'] ?? '' }}</td>
                                                <td class="c ris-code" style="{{ $cell('unit', $fillRow) }}">{{ $line['unit'] ?? '' }}</td>
                                                <td style="{{ $cell('description', $fillRow) }}">
                                                    <div class="item">{{ $line['description'] ?? '' }}</div>
                                                    @foreach ($units as $unit)
                                                        @php
                                                            $parts = array_filter([
                                                                filled($unit['brand'] ?? null) ? 'Brand: '.$unit['brand'] : null,
                                                                filled($unit['model'] ?? null) ? 'Model: '.$unit['model'] : null,
                                                                filled($unit['serial_number'] ?? null) ? 'Serial: '.$unit['serial_number'] : null,
                                                            ]);
                                                        @endphp
                                                        @if ($parts !== [])
                                                            <div class="unit-line">{{ implode('  /  ', $parts) }}</div>
                                                        @endif
                                                    @endforeach
                                                </td>
                                                <td class="c" style="{{ $cell('quantity', $fillRow) }}">{{ $quantity($line['quantity'] ?? null) }}</td>
                                                <td class="c tick" style="{{ $cell('yes', $fillRow) }}">{{ $available === 'Yes' ? '✓' : '' }}</td>
                                                <td class="c tick" style="{{ $cell('no', $fillRow) }}">{{ $available === 'No' ? '✓' : '' }}</td>
                                                <td class="c" style="{{ $cell('issue', $fillRow) }}">{{ $quantity($line['issue_qty'] ?? null) }}</td>
                                                <td style="{{ $cell('remarks', $fillRow) }}">{{ $line['remarks'] ?? '' }}</td>
                                            </tr>
                                        @endforeach
                                        @for ($blank = 0; $blank < ($panel['blank_rows'] ?? 0); $blank++)
                                            @php $fillRow = $blank === ($panel['blank_rows'] ?? 0) - 1; @endphp
                                            <tr class="ris-blank-row">
                                                <td style="{{ $cell('stock', $fillRow) }}"></td>
                                                <td style="{{ $cell('unit', $fillRow) }}"></td>
                                                <td style="{{ $cell('description', $fillRow) }}" @class(['nothing' => $panel['is_last'] && $blank === 0])>
                                                    @if ($panel['is_last'] && $blank === 0)
                                                        *** NOTHING FOLLOWS ***
                                                    @endif
                                                </td>
                                                <td style="{{ $cell('quantity', $fillRow) }}"></td>
                                                <td style="{{ $cell('yes', $fillRow) }}"></td>
                                                <td style="{{ $cell('no', $fillRow) }}"></td>
                                                <td style="{{ $cell('issue', $fillRow) }}"></td>
                                                <td style="{{ $cell('remarks', $fillRow) }}"></td>
                                            </tr>
                                        @endfor
                                    </table>
                                </div>

                                <table class="grid ris-foot">
                                    <tr>
                                        <td class="ris-purpose">Purpose: {{ $purpose }}</td>
                                    </tr>
                                    <tr>
                                        <td class="ris-spacer"></td>
                                    </tr>
                                </table>

                                {{-- A sibling of the tables above, not nested in a cell, so its outer lines fall on the same x as theirs --}}
                                <div class="ris-sign">
                                    @include('pdf.partials.property-signatures', [
                                        'layout' => 'shared',
                                        'positionLabel' => 'Designation:',
                                        'columns' => [
                                            'Requested by:' => $requested_by ?? [],
                                            'Approved by:' => $approved_by ?? [],
                                            'Issued by:' => $issued_by ?? [],
                                            'Received by:' => $received_by ?? [],
                                        ],
                                    ])
                                </div>

                                <div class="ris-page">Page {{ $panel['number'] }} of {{ $panel['count'] }}</div>
                            </div>
                        @else
                            <div class="ris-blank">&nbsp;</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
    @endforeach
</body>
</html>

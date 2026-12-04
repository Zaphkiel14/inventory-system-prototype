{{--
One RIS panel (a half sheet): the whole form, with this panel's item rows. Shared by pdf/ris and pdf/ris-batch.
Expects $document (a RisDocument::for array) and $panel (one of its $document['panels']).
--}}
@php
    $quantity = fn ($value): string => $value === null || $value === '' ? '' : (is_numeric($value) ? number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2) : (string) $value);

    /*
     * Height of this document's item area, in pt (RisDocument's item_area_pt, the splitter's row budget).
     * Fixed so the footers of the left and right halves line up whatever the row count; the splitter
     * fills it with item rows and ruled blank rows (15pt + 9pt per extra line).
     */
    $bodyHeight = $document['item_area_pt'];

    /* Column widths in %, shared by the headings, the item rows and the ruling behind them (they must match). */
    $columns = ['stock' => 10, 'unit' => 7, 'description' => 37, 'quantity' => 8, 'yes' => 5, 'no' => 5, 'issue' => 8, 'remarks' => 20];
@endphp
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
                        @if (filled($document['logo_left'] ?? null))
                            <img src="{{ $document['logo_left'] }}" alt="" class="ris-logo-img">
                        @endif
                    </td>
                    <td class="ris-heading">
                        <div class="ris-entity"><span>{{ $document['entity_name'] }}</span></div>
                        <div class="ris-caption">Entity Name</div>
                    </td>
                    <td class="ris-logo-right">
                        @if (filled($document['logo_right'] ?? null))
                            <img src="{{ $document['logo_right'] }}" alt="" class="ris-logo-img">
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
                                <td class="ris-fund-fill">{{ $document['fund_cluster'] }}</td>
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
            Division: <span class="fill">{{ $document['division'] }}</span>
        </td>
        <td colspan="5" class="ris-meta-cell">
            Responsibility Center Code: <span class="fill">{{ $document['rc_code'] }}</span>
        </td>
    </tr>
    <tr>
        <td colspan="3" class="ris-meta-cell">
            Office: <span class="fill">{{ $document['office'] }}</span>
        </td>
        <td colspan="5" class="ris-meta-cell">
            RIS No.: <span class="fill">{{ $document['ris_number'] }}</span>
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
                $continued = $line['continued'] ?? false;
                $fillRow = $loop->last && ($panel['blank_rows'] ?? 0) === 0;
            @endphp
            <tr>
                <td class="c ris-code" style="{{ $cell('stock', $fillRow) }}">{{ $line['stock_no'] ?? '' }}</td>
                <td class="c ris-code" style="{{ $cell('unit', $fillRow) }}">{{ $line['unit'] ?? '' }}</td>
                <td style="{{ $cell('description', $fillRow) }}">
                    <div class="item">{{ $line['description'] ?? '' }}{{ $continued ? \App\Services\Property\RisPanelSplitter::CONTINUED_SUFFIX : '' }}</div>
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
        <td class="ris-purpose">Purpose: {{ $document['purpose'] }}</td>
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
            'Requested by:' => $document['requested_by'] ?? [],
            'Approved by:' => $document['approved_by'] ?? [],
            'Issued by:' => $document['issued_by'] ?? [],
            'Received by:' => $document['received_by'] ?? [],
        ],
    ])
</div>

<div class="ris-page">Page {{ $panel['number'] }} of {{ $panel['count'] }}</div>

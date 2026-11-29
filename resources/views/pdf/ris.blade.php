@php
    $quantity = fn ($value): string => $value === null || $value === '' ? '' : (is_numeric($value) ? number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2) : (string) $value);
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Requisition and Issue Slip {{ $ris_number }}</title>
@include('pdf.partials.property-form-styles')
<style>
    /*
     * RIS-only. The form is drawn as one table, split in two because dompdf repeats a whole <thead>:
     *   table.ris-top    page 1 only: letterhead and Fund Cluster (no bottom border)
     *   table.ris-lines  <thead> repeated on every page: Division/RC Code and Office/RIS No. (colspan 3 / 5,
     *                    so the divider meets the Description|Quantity line at 56%), then the column headings;
     *                    then the item rows, Purpose and the signatures (nested in a full-width cell, top border dropped)
     */
    table.grid td.ris-meta { text-align: left; vertical-align: middle; }
    table.ris-top, table.grid.ris-lines { margin-top: 0; }
    table.ris-top td { border: 1px solid #000; padding: 3px 4px; vertical-align: middle; }
    table.ris-top tr.ris-last td { border-bottom: none; }

    /* Letterhead: left logo | title, entity name, caption | right logo + form box */
    table.ris-top td.ris-head-cell { padding: 6px 6px 4px 6px; }
    table.ris-head td { border: none; padding: 0; vertical-align: middle; }
    table.ris-head td.ris-logo { width: 14%; }
    table.ris-head td.ris-logo-right { width: 11%; text-align: right; padding-right: 6px; }
    table.ris-head td.ris-formbox-cell { width: 10%; }
    .ris-logo-img { height: 50px; width: auto; }
    .ris-heading { text-align: center; }
    .ris-title { font-size: 13px; font-weight: bold; letter-spacing: 0.5px; }
    .ris-entity { margin-top: 6px; font-size: 11px; font-weight: bold; text-transform: uppercase; }
    .ris-entity span { border-bottom: 1px solid #000; padding: 0 10px 1px 10px; }
    .ris-caption { margin-top: 2px; font-size: 7px; font-style: italic; }
    .ris-formbox { border: 1px solid #000; padding: 2px 3px; text-align: center; font-size: 7px; line-height: 1.35; }

    table.ris-top td.ris-fund { text-align: right; padding: 4px 6px; }

    /* Division/Office rows, column groups, tick marks, NOTHING FOLLOWS */
    .group { font-style: italic; font-size: 9px; }
    .tick { font-size: 10px; }
    .nothing { text-align: center; font-weight: bold; letter-spacing: 1px; padding: 5px; }

    /* Signatures nested in the last row: the cell adds no border of its own and the block drops its top line */
    table.grid td.ris-sign-cell { border: none; padding: 0; }
    table.grid td.ris-sign-cell table.sign tr:first-child td { border-top: none; }
</style>
</head>
<body>
    <div class="appendix">Appendix 63</div>

    <table class="ris-top">
        <tr>
            <td colspan="2" class="ris-head-cell">
                <table class="ris-head">
                    <tr>
                        <td class="ris-logo">
                            @if (filled($logo_left ?? null))
                                <img src="{{ $logo_left }}" alt="" class="ris-logo-img">
                            @endif
                        </td>
                        <td class="ris-heading">
                            <div class="ris-title">REQUISITION AND ISSUE SLIP</div>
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
        <tr class="ris-last">
            <td colspan="2" class="ris-fund">
                Fund Cluster: <span class="fill">{{ $fund_cluster }}</span>
            </td>
        </tr>
    </table>

    <table class="grid ris-lines">
        <thead>
            <tr>
                <td colspan="3" class="ris-meta">
                    Division: <span class="fill">{{ $division }}</span>
                </td>
                <td colspan="5" class="ris-meta">
                    Responsibility Center Code: <span class="fill">{{ $rc_code }}</span>
                </td>
            </tr>
            <tr>
                <td colspan="3" class="ris-meta">
                    Office: <span class="fill">{{ $office }}</span>
                </td>
                <td colspan="5" class="ris-meta">
                    RIS No.: <span class="fill">{{ $ris_number }}</span>
                </td>
            </tr>
            <tr>
                <th colspan="4" class="group">Requisition</th>
                <th colspan="2" class="group">Stock Available?</th>
                <th colspan="2" class="group">Issue</th>
            </tr>
            <tr>
                <th style="width: 9%;">Stock No.</th>
                <th style="width: 7%;">Unit</th>
                <th style="width: 40%;">Description</th>
                <th style="width: 7%;">Quantity</th>
                <th style="width: 5%;">Yes</th>
                <th style="width: 5%;">No</th>
                <th style="width: 7%;">Quantity</th>
                <th style="width: 20%;">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                @php
                    $available = $line['stock_available'] ?? null;
                    $units = $line['units'] ?? [];
                @endphp
                <tr>
                    <td class="c">{{ $line['stock_no'] ?? '' }}</td>
                    <td class="c">{{ $line['unit'] ?? '' }}</td>
                    <td>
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
                    <td class="c">{{ $quantity($line['quantity'] ?? null) }}</td>
                    <td class="c tick">{{ $available === 'Yes' ? '✓' : '' }}</td>
                    <td class="c tick">{{ $available === 'No' ? '✓' : '' }}</td>
                    <td class="c">{{ $quantity($line['issue_qty'] ?? null) }}</td>
                    <td>{{ $line['remarks'] ?? '' }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="8" class="nothing">*** NOTHING FOLLOWS ***</td>
            </tr>
            <tr>
                <td colspan="8" style="height: 30px;">
                    Purpose: {{ $purpose }}
                </td>
            </tr>
            <tr>
                <td colspan="8" class="ris-sign-cell">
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
                </td>
            </tr>
        </tbody>
    </table>
</body>
</html>

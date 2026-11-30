@php
    $peso = fn ($value): string => $value === null || $value === '' ? '' : '₱'.number_format((float) $value, 2);
    $quantity = fn ($value): string => $value === null || $value === '' ? '' : (is_numeric($value) ? number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 2) : (string) $value);
    $acquired = fn ($value): string => $value instanceof \DateTimeInterface ? $value->format('F j, Y') : (string) ($value ?? '');
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Property Acknowledgment Receipt {{ $document_number }}</title>
@include('pdf.partials.property-form-styles')
@include('pdf.partials.ics-styles')
</head>
<body>
    @include('pdf.partials.coa-letterhead', [
        'appendix' => 'Appendix 71',
        'boxLines' => ['PAR', 'Rev 0', '17 September 2018'],
        'showSection' => false,
    ])

    <div class="ics-title">PROPERTY ACKNOWLEDGMENT RECEIPT</div>

    <table class="meta">
        <tr>
            <td class="label meta-strong" style="width: 11%;">Fund Cluster:</td>
            <td class="fill meta-strong" style="width: 44%;">{{ $fund_cluster }}</td>
            <td class="label meta-strong" style="width: 15%; padding-left: 16px;">PAR No.:</td>
            <td class="fill meta-strong">{{ $document_number }}</td>
        </tr>
    </table>

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 8%;">Quantity</th>
                <th style="width: 7%;">Unit</th>
                <th style="width: 40%;">Description</th>
                <th style="width: 14%;">Property Number</th>
                <th style="width: 17%;">Date Acquired</th>
                <th style="width: 14%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td class="c">{{ $quantity($line['quantity'] ?? null) }}</td>
                    <td class="c">{{ $line['unit'] ?? '' }}</td>
                    <td>@include('pdf.partials.property-line-description', ['line' => $line])</td>
                    <td class="c">{{ $line['property_number'] ?? '' }}</td>
                    <td class="c">{{ $acquired($line['date_acquired'] ?? null) }}</td>
                    <td class="r">{{ $peso($line['total_cost'] ?? $line['unit_cost'] ?? null) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @include('pdf.partials.ics-signatures', [
        'columns' => [
            'Received by:' => $to ?? [],
            'Issued by:' => $from ?? [],
        ],
        'nameCaptions' => [
            'Received by:' => 'Signature over Printed Name of End User',
            'Issued by:' => 'Signature over Printed Name of Supply and/or Property Custodian',
        ],
        'twoLineNameCaption' => true,
    ])
</body>
</html>

@php
    $document = compact(
        'entity_name', 'logo_left', 'logo_right', 'fund_cluster', 'division', 'office', 'rc_code', 'ris_number',
        'purpose', 'item_area_pt', 'requested_by', 'approved_by', 'issued_by', 'received_by',
    );

    $sheets = array_chunk($panels, 2);
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Requisition and Issue Slip {{ $ris_number }}</title>
@include('pdf.partials.property-form-styles')
@include('pdf.partials.ris-styles')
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
                                @include('pdf.partials.ris-panel', ['document' => $document, 'panel' => $panel])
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

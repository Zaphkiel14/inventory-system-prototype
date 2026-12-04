{{--
Several RIS in one landscape PDF. Expects $documents: RisDocument::for arrays, all of one paper size.
Panels are packed in sequence across documents, two to a sheet: a document that ends on a left half is
followed on that sheet's right half, one that ends on a right half is followed on a new sheet. Each
document keeps its own "Page x of y".
--}}
@php
    $sheets = array_chunk(
        collect($documents)
            ->flatMap(fn (array $document): array => array_map(fn (array $panel): array => [$document, $panel], $document['panels']))
            ->all(),
        2,
    );
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Requisition and Issue Slips</title>
@include('pdf.partials.property-form-styles')
@include('pdf.partials.ris-styles')
</head>
<body>
    @foreach ($sheets as $sheet)
        <table class="ris-sheet{{ $loop->last ? '' : ' ris-sheet-break' }}">
            <tr>
                @foreach ([0, 1] as $side)
                    <td class="ris-half {{ $side === 0 ? 'ris-half-left' : 'ris-half-right' }}">
                        @if (isset($sheet[$side]))
                            <div class="ris-panel">
                                @include('pdf.partials.ris-panel', ['document' => $sheet[$side][0], 'panel' => $sheet[$side][1]])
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

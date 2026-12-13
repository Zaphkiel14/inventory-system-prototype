{{--
One property tag (Property Tag, Rev 0 · 21 November 2022), drawn inside a fixed
box positioned absolutely in mm, so labels and values always print together.

Expects:
  $x, $y, $width, $height   position and size in mm (calibration offsets already applied)
  $tag                      PropertyTagContent::for() content, or null/[] for a blank sticker
  $blank                    true prints the design with empty value boxes (blank stickers)
  $logo                     data URI of the hospital seal, or null
  $entity_name              hospital name (Property Settings)
  $qr                       true adds the white QR box beside the field rows (temporary)
  $qr_image, $number_label  the QR data URI and the number's label, when $qr is true

Design: emerald (#047857) sticker inside a yellow (#FACC15) border that sits
inside $width × $height, so the outer size never changes. The header holds the
seal and, in one text column (headerTextWidthFor) centred as a block, the white
agency lines and the entity name (1–2 lines), all bold at the one size from
headerNameLines(). The small yellow PROPERTY TAG box (three plain, left-aligned
lines of one size) is pinned to the top-right corner, out of the header flow,
beside lines 1–2. Each field has a yellow
label and a white value box; all value boxes start at the same x.

Every size comes from App\Services\Property\TagTextFitter (its *_MM / *_PT
constants are mm/pt at the 90 × 55 reference and are multiplied by $scale),
so the fitter's maths is exactly what prints. Value sizes and line breaks:
each value gets the largest size that fits on one line, else exactly two
lines, else is cut with "…". Each line is its own nowrap div, so dompdf
never adds a third line and nothing leaves its box.
--}}
@use('App\Services\Property\TagTextFitter', 'Fitter')
@php
    $blank = (bool) ($blank ?? false);
    $tag = $tag ?? [];
    $qr = (bool) ($qr ?? false);

    $emerald = '#047857';
    $yellow = '#FACC15';

    $scale = Fitter::scaleFor($width, $height);
    $tableWidth = Fitter::tableWidthFor($width, $scale);
    $rowsWidth = Fitter::rowsTableWidthFor($width, $height, $qr);
    $labelPercent = round(Fitter::labelPercentFor($width, $height, $qr), 2);
    $boxHeight = Fitter::boxHeightFor($height, $scale);
    $headerTextWidth = Fitter::headerTextWidthFor($width, $scale);
    $headerName = Fitter::headerNameLines((string) ($entity_name ?? ''), $width, $height);

    $pt = fn (float $size): string => round($size * $scale, 2).'pt';
    $mm = fn (float $size): string => round($size * $scale, 3).'mm';
    $lineMm = fn (float $sizePt): float => $sizePt * Fitter::RENDERED_LINE_EM * Fitter::PT_TO_MM;

    $dateCost = collect([
        ($tag['date_acquired'] ?? null) instanceof \DateTimeInterface ? $tag['date_acquired']->format('m/d/Y') : null,
        filled($tag['cost'] ?? null) ? '₱'.number_format((float) $tag['cost'], 2) : null,
    ])->filter()->implode(' / ');

    // [label, value, monospace, label size pt at reference]
    $rows = [
        ['Property No.:', $tag['property_number'] ?? null, true, 7],
        ['Item:', $tag['item'] ?? null, false, 5],
        ['Model:', $tag['model'] ?? null, false, 5],
        ['Serial No.:', $tag['serial_number'] ?? null, true, 5],
        ['Date Acquired/Cost:', $dateCost, false, 5],
        ['Accountable Person:', $tag['accountable_person'] ?? null, false, 5],
        ['Inventory Committee Rep.:', null, false, 5],
    ];

    // Every header line is bold at the one size headerNameLines() returns.
    $headerLine = 'font-size: '.round($headerName['size_pt'], 2).'pt; font-weight: bold; color: #FFFFFF; text-align: center; white-space: nowrap; padding: 0; line-height: 1.15;';
@endphp
{{-- Outer box: yellow, exactly $width × $height; the emerald inner box sits one border width in --}}
<div style="position: absolute; left: {{ round($x, 3) }}mm; top: {{ round($y, 3) }}mm; width: {{ round($width, 3) }}mm; height: {{ round($height, 3) }}mm; overflow: hidden; background-color: {{ $yellow }}; font-family: 'DejaVu Sans', sans-serif; color: #000;">
    <div style="position: absolute; left: {{ $mm(Fitter::BORDER_MM) }}; top: {{ $mm(Fitter::BORDER_MM) }}; width: {{ round($width - 2 * Fitter::BORDER_MM * $scale, 3) }}mm; height: {{ round($height - 2 * Fitter::BORDER_MM * $scale, 3) }}mm; overflow: hidden; background-color: {{ $emerald }};">

        {{-- Header: seal | all agency and name lines centred in one text column (headerTextWidthFor) --}}
        <table style="width: {{ round($tableWidth, 3) }}mm; height: {{ $mm(Fitter::HEADER_MM) }}; margin: 0 {{ $mm(Fitter::SIDE_MM) }}; border-collapse: collapse;">
            <tr>
                <td style="width: {{ $mm(Fitter::HEADER_LOGO_MM) }}; height: {{ $mm(Fitter::HEADER_MM) }}; padding: 0; vertical-align: middle; text-align: left;">
                    @if (filled($logo ?? null))
                        <img src="{{ $logo }}" alt="" style="width: {{ $mm(Fitter::HEADER_LOGO_MM) }}; height: auto;">
                    @endif
                </td>
                <td style="width: {{ round($headerTextWidth, 3) }}mm; height: {{ $mm(Fitter::HEADER_MM) }}; padding: 0; vertical-align: middle;">
                    <div style="{{ $headerLine }}">Republic of the Philippines</div>
                    <div style="{{ $headerLine }}">Department of Health</div>
                    <div style="{{ $headerLine }}">Eastern Visayas</div>
                    @foreach ($headerName['lines'] as $nameText)
                        <div style="{{ $headerLine }}">{{ $nameText }}</div>
                    @endforeach
                </td>
            </tr>
        </table>

        {{-- PROPERTY TAG box: pinned top-right, out of the header flow, beside lines 1–2 --}}
        <div style="position: absolute; top: {{ $mm(Fitter::SIDE_MM) }}; right: {{ $mm(Fitter::SIDE_MM) }}; background-color: {{ $yellow }}; color: #000; text-align: left; font-size: {{ $pt(3.4) }}; padding: {{ $mm(0.25) }} {{ $mm(0.6) }}; line-height: 1.1; white-space: nowrap;">
            <div>PROPERTY TAG</div>
            <div>Rev 0</div>
            <div>21 November 2022</div>
        </div>

        {{-- Field rows: one table so each label stays beside its value box --}}
        <table style="width: {{ round($rowsWidth, 3) }}mm; margin: 0 {{ $mm(Fitter::SIDE_MM) }}; border-collapse: collapse; table-layout: fixed;">
            @foreach ($rows as [$label, $value, $mono, $labelPt])
                @php
                    $fitted = $blank ? ['size_pt' => Fitter::MAX_PT * $scale, 'lines' => []] : Fitter::fitForTag($value, $width, $height, $qr);
                    $padTop = max(0, ($boxHeight - max(1, count($fitted['lines'])) * $lineMm($fitted['size_pt'])) / 2);
                @endphp
                <tr>
                    <td style="width: {{ $labelPercent }}%; height: {{ round($boxHeight, 3) }}mm; padding: {{ $mm(Fitter::ROW_GAP_MM) }} 0 0 0; vertical-align: middle; font-size: {{ $pt($labelPt) }}; font-weight: bold; color: {{ $yellow }}; white-space: nowrap; overflow: hidden;">
                        {{ $label }}
                    </td>
                    <td style="width: {{ 100 - $labelPercent }}%; height: {{ round($boxHeight, 3) }}mm; padding: {{ $mm(Fitter::ROW_GAP_MM) }} 0 0 0; vertical-align: top;">
                        <div style="height: {{ round($boxHeight, 3) }}mm; overflow: hidden; background-color: #FFFFFF; color: #000; padding: 0 {{ $mm(Fitter::BOX_PAD_MM) }}; text-align: left;">
                            <div style="padding-top: {{ round($padTop, 3) }}mm; font-size: {{ round($fitted['size_pt'], 2) }}pt; line-height: 1.1;{{ $mono ? " font-family: 'DejaVu Sans Mono', monospace;" : '' }}">
                                @foreach ($fitted['lines'] as $line)
                                    <div style="white-space: nowrap; overflow: hidden;">{{ $line }}</div>
                                @endforeach
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </table>
    @includeWhen($qr, 'pdf.partials.property-tag-qr', [
        'width' => $width,
        'height' => $height,
        'scale' => $scale,
        'qr_image' => $qr_image ?? null,
        'number' => $tag['property_number'] ?? null,
        'number_label' => $number_label ?? null,
        'blank' => $blank,
    ])</div>
</div>

{{--
Temporary white QR box of a property tag, placed by pdf.partials.property-tag
inside its emerald box, to the right of the field rows and level with the value
boxes: a label line, the square QR code and the number line.

Expects:
  $width, $height, $scale   size in mm and scale of the whole tag
  $qr_image                 data URI of the QR image, or null
  $number                   the tag's Inventory Item No. / Property No., or null
  $number_label             which of the two it is
  $blank                    true for blank stickers

Without a QR (no number yet, or a blank sticker) the box stays empty so it can
be written on by hand. Every size comes from TagTextFitter.
--}}
@use('App\Services\Property\TagTextFitter', 'Fitter')
@php
    $pad = round(Fitter::QR_PAD_MM * $scale, 3);
    $qrSize = round(Fitter::qrSizeFor($width, $height), 3);
    $textWidth = Fitter::qrTextWidthFor($width, $height);
    $textHeight = Fitter::qrTextHeightFor($width, $height);
    $fitted = Fitter::fit($number ?? null, $textWidth, $scale, $textHeight);

    // One fixed box for the label line and one for the number.
    $lineBox = 'width: '.round($textWidth, 3).'mm; height: '.round($textHeight, 3).'mm; overflow: hidden; text-align: center; line-height: 1.1;';
@endphp
<div style="position: absolute; top: {{ round(Fitter::qrBoxTopFor($width, $height), 3) }}mm; right: {{ round(Fitter::SIDE_MM * $scale, 3) }}mm; width: {{ round(Fitter::qrColumnWidthFor($width, $height), 3) }}mm; height: {{ round(Fitter::qrBoxHeightFor($width, $height), 3) }}mm; overflow: hidden; background-color: #FFFFFF; color: #000;">
    @if (! $blank && filled($qr_image ?? null))
        <div style="position: absolute; left: {{ $pad }}mm; top: {{ $pad }}mm; width: {{ round($textWidth, 3) }}mm;">
            <div style="{{ $lineBox }} font-size: {{ round(Fitter::QR_LABEL_PT * $scale, 2) }}pt; font-weight: bold; white-space: nowrap;">{{ $number_label ?? '' }}</div>
            <img src="{{ $qr_image }}" alt="" style="display: block; width: {{ $qrSize }}mm; height: {{ $qrSize }}mm; margin: 0 auto;">
            <div style="{{ $lineBox }} font-family: 'DejaVu Sans Mono', monospace; font-size: {{ round($fitted['size_pt'], 2) }}pt;">
                @foreach ($fitted['lines'] as $line)
                    <div style="white-space: nowrap; overflow: hidden;">{{ $line }}</div>
                @endforeach
            </div>
        </div>
    @endif
</div>

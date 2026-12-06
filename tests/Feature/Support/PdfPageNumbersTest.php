<?php

use App\Support\PdfPageNumbers;
use Barryvdh\DomPDF\Facade\Pdf;

it('stamps "Page N of M" on every page of the rendered PDF', function () {
    $pdf = Pdf::loadHTML('<p>one</p><div style="page-break-before: always">two</div>')->setPaper('a4', 'portrait');

    PdfPageNumbers::add($pdf);

    // Streams are compressed by default; switch that off so the text is readable.
    $pdf->getDomPDF()->getCanvas()->get_cpdf()->options['compression'] = false;
    $text = str_replace("\0", '', $pdf->output());

    expect($text)->toContain('(Page 1 of 2)')->toContain('(Page 2 of 2)');
});

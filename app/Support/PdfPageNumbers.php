<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;

/**
 * Stamps a "Page X of Y" footer on every page of a rendered dompdf document.
 */
final class PdfPageNumbers
{
    /**
     * Render the PDF and draw the footer at the bottom right.
     */
    public static function add(PDF $pdf): PDF
    {
        $pdf->render();

        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $canvas->page_text(
            $canvas->get_width() - 90,
            $canvas->get_height() - 28,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $metrics->getFont('DejaVu Sans') ?? $metrics->getFont('Helvetica'),
            8,
            [0.42, 0.45, 0.5],
        );

        return $pdf;
    }
}

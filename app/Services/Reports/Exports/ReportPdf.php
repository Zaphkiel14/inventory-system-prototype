<?php

namespace App\Services\Reports\Exports;

use App\Enums\ReportSection;
use App\Services\Reports\ReportPeriod;
use App\Support\DocumentLogo;
use App\Support\PdfPageNumbers;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportPdf
{
    /**
     * @param  list<array{section: ReportSection, data: mixed, chart: ?string}>  $blocks
     */
    public function download(ReportPeriod $period, array $blocks, string $generatedBy, string $filename): StreamedResponse
    {
        $pdf = Pdf::loadView('pdf.reports', [
            'period' => $period,
            'blocks' => $blocks,
            'generatedBy' => $generatedBy,
            'generatedAt' => now(),
            'logo' => DocumentLogo::dataUri(),
        ])->setPaper('a4', 'portrait');

        PdfPageNumbers::add($pdf);

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }
}

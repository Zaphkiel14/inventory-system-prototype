<?php

namespace App\Http\Controllers\Property;

use App\Enums\PropertyDocumentType;
use App\Http\Controllers\Controller;
use App\Models\PropertyDocuments;
use App\Services\Property\PdfLimits;
use App\Services\Property\PropertyDocumentPageFooter;
use App\Services\Property\PropertyDocumentPrint;
use App\Support\PropertySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Streams an ICS (pdf.ics) or PAR (pdf.par) inline, on the paper size from
 * the property settings, with "Page x of y" in the footer.
 */
class PropertyDocumentPdfController extends Controller
{
    public function __invoke(PropertyDocuments $document): Response
    {
        PdfLimits::raise();

        $isIcs = $document->type === PropertyDocumentType::Ics;

        $pdf = Pdf::loadView($isIcs ? 'pdf.ics' : 'pdf.par', PropertyDocumentPrint::for($document))
            ->setPaper(PropertySettings::paperSize()->value, 'portrait');

        $pdf->render();
        PropertyDocumentPageFooter::wholePdf($pdf->getDomPDF());

        $name = filled($document->document_number)
            ? ($isIcs ? 'ICS' : 'PAR').'-'.Str::slug((string) $document->document_number)
            : "DRAFT-{$document->id}";

        return $pdf->stream("{$name}.pdf");
    }
}

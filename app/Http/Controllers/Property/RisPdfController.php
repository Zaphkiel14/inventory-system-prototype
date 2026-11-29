<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\Requisitions;
use App\Services\Property\RisDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Streams a requisition's RIS (Appendix 63) inline, on a landscape sheet of
 * the paper size from the property settings. Each half of the sheet is one
 * panel, and the view prints the panel's own "Page x of y". Any requisition
 * prints, approved or not; the filename falls back to the request number.
 */
class RisPdfController extends Controller
{
    public function __invoke(Requisitions $requisition): Response
    {
        $data = RisDocument::for($requisition);

        $pdf = Pdf::loadView('pdf.ris', $data)->setPaper($data['paper_size'], 'landscape');

        $number = Str::slug($requisition->ris_number ?? $requisition->request_number);

        return $pdf->stream("RIS-{$number}.pdf");
    }
}

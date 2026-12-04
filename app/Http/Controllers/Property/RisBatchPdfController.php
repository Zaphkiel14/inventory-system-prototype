<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\Requisitions;
use App\Services\Property\PdfLimits;
use App\Services\Property\RisBatch;
use App\Services\Property\RisDocument;
use App\Support\PropertySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Streams the RIS of several requisitions as one landscape PDF (pdf.ris-batch),
 * in the order of `ids`. The half-sheet panels of all documents are packed one
 * after another, and each RIS keeps its own "Page x of y". Any requisition
 * prints, as with the single RIS. Printing changes and logs nothing.
 *
 * Rendering is expensive, so requisitions and lines are capped and each user
 * renders one batch at a time.
 */
class RisBatchPdfController extends Controller
{
    /** Outlives the time limit, so a render that dies can't block for good. */
    private const LOCK_SECONDS = 150;

    public function __invoke(Request $request): Response
    {
        $value = $request->query('ids');
        $ids = collect(explode(',', is_string($value) ? $value : ''))
            ->map(fn (string $id) => (int) trim($id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        abort_if($ids->isEmpty(), 404);
        abort_if($ids->count() > RisBatch::MAX_SELECTION, 422, RisBatch::tooManyMessage());

        $order = $ids->flip();
        $requisitions = Requisitions::query()
            ->whereKey($ids->all())
            ->get()
            ->sortBy(fn (Requisitions $requisition) => $order[$requisition->id])
            ->values();

        abort_if($requisitions->isEmpty(), 404);

        $lines = RisBatch::lineCount($requisitions->modelKeys());

        abort_if($lines > RisBatch::MAX_LINES, 422, RisBatch::tooManyLinesMessage($lines));

        $lock = Cache::lock('ris-batch-pdf:'.Auth::id(), self::LOCK_SECONDS);

        abort_unless($lock->get(), 429, 'A batch print is already being prepared. Try again when it finishes.');

        try {
            return $this->render($requisitions);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  Collection<int, Requisitions>  $requisitions
     */
    private function render(Collection $requisitions): Response
    {
        PdfLimits::raise();
        $requisitions->load(RisDocument::relations());

        $pdf = Pdf::loadView('pdf.ris-batch', [
            'documents' => array_values($requisitions->map(fn (Requisitions $requisition) => RisDocument::for($requisition))->all()),
        ])->setPaper(PropertySettings::paperSize()->value, 'landscape');

        return $pdf->stream('RIS-batch-'.now()->format('Ymd-His').'.pdf');
    }
}

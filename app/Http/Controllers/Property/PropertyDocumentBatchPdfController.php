<?php

namespace App\Http\Controllers\Property;

use App\Enums\PropertyDocumentType;
use App\Http\Controllers\Controller;
use App\Livewire\PropertyManagement\PropertyDocumentList;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Services\Property\PdfLimits;
use App\Services\Property\PropertyDocumentPageFooter;
use App\Services\Property\PropertyDocumentPrint;
use App\Support\PropertySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMElement;
use Dompdf\Canvas;
use Dompdf\Frame;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Streams several numbered ICS (pdf.ics-batch) or PAR (pdf.par-batch)
 * documents as one PDF, in the order of `ids`, each numbered "Page x of y" on
 * its own. Printing changes and logs nothing.
 *
 * Rendering is expensive, so the lines are capped and each user renders one
 * batch at a time.
 *
 * Each view wraps a document in an element with id "batch-document-{index}";
 * the page it is first drawn on is where that document's numbering starts.
 */
class PropertyDocumentBatchPdfController extends Controller
{
    private const ANCHOR_PREFIX = 'batch-document-';

    /** Outlives the time limit, so a render that dies can't block for good. */
    private const LOCK_SECONDS = 150;

    public function __invoke(Request $request): Response
    {
        $type = PropertyDocumentType::tryFrom($this->queryString($request, 'type'));
        $ids = collect(explode(',', $this->queryString($request, 'ids')))
            ->map(fn (string $id) => (int) trim($id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        abort_if($type === null || $ids->isEmpty(), 404);
        abort_if(
            $ids->count() > PropertyDocumentList::MAX_SELECTION,
            422,
            'Print at most '.PropertyDocumentList::MAX_SELECTION.' documents at a time.',
        );

        $order = $ids->flip();
        $documents = PropertyDocuments::query()
            ->where('type', $type)
            ->whereNotNull('document_number')
            ->whereKey($ids->all())
            ->get()
            ->sortBy(fn (PropertyDocuments $document) => $order[$document->id])
            ->values();

        abort_if($documents->isEmpty(), 404);

        $lines = PropertyDocumentLines::query()->whereIn('property_document_id', $documents->modelKeys())->count();

        abort_if($lines > PropertyDocumentList::MAX_BATCH_LINES, 422, PropertyDocumentList::tooManyLinesMessage($lines));

        $lock = Cache::lock('property-documents-batch-pdf:'.Auth::id(), self::LOCK_SECONDS);

        abort_unless($lock->get(), 429, 'A batch print is already being prepared. Try again when it finishes.');

        try {
            return $this->render($type, $documents);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  Collection<int, PropertyDocuments>  $documents
     */
    private function render(PropertyDocumentType $type, Collection $documents): Response
    {
        PdfLimits::raise();
        $documents->load(['lines' => fn ($query) => $query->orderBy('id')]);

        $isIcs = $type === PropertyDocumentType::Ics;

        $pdf = Pdf::loadView($isIcs ? 'pdf.ics-batch' : 'pdf.par-batch', [
            'documents' => array_values($documents->map(fn (PropertyDocuments $document) => PropertyDocumentPrint::for($document))->all()),
        ])->setPaper(PropertySettings::paperSize()->value, 'portrait');

        $dompdf = $pdf->getDomPDF();
        $startPages = [];

        $dompdf->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function (Frame $frame, Canvas $canvas) use (&$startPages): void {
                $node = $frame->get_node();

                if ($node instanceof DOMElement && str_starts_with($node->getAttribute('id'), self::ANCHOR_PREFIX)) {
                    $startPages[$node->getAttribute('id')] ??= $canvas->get_page_number();
                }
            },
        ]]);

        $pdf->render();

        if (count($startPages) !== $documents->count()) {
            throw new LogicException('The batch view must wrap every document in its own "'.self::ANCHOR_PREFIX.'{index}" element.');
        }

        PropertyDocumentPageFooter::perDocument($dompdf, array_values($startPages));

        return $pdf->stream(($isIcs ? 'ICS' : 'PAR').'-batch-'.now()->format('Ymd-His').'.pdf');
    }

    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}

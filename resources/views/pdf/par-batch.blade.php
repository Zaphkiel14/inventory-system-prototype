{{--
Several Property Acknowledgment Receipts in one PDF, each starting on a new page.
Expects $documents, a 0-based list of
PropertyDocumentPrint::for() arrays. PropertyDocumentBatchPdfController numbers the pages by the
batch-document-{index} id, one per document, so keep it as it is.
--}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Property Acknowledgment Receipts</title>
@include('pdf.partials.property-form-styles')
@include('pdf.partials.ics-styles')
</head>
<body>
    @foreach ($documents as $index => $document)
        <div class="batch-document" id="batch-document-{{ $index }}" style="{{ $index > 0 ? 'page-break-before: always;' : '' }}">
            @include('pdf.partials.par-document', $document)
        </div>
    @endforeach
</body>
</html>

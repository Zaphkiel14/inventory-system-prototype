<?php

use App\Enums\PropertyDocumentType;
use App\Livewire\PropertyManagement\PropertyDocumentList;
use App\Models\AuditLogs;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\User;
use App\Services\Property\PropertyDocumentPageFooter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;

function batchDocument(PropertyDocumentType $type, ?string $number): PropertyDocuments
{
    $factory = $type === PropertyDocumentType::Ics
        ? PropertyDocuments::factory()->ics()
        : PropertyDocuments::factory()->par();

    if ($number !== null) {
        $factory = $factory->finalized();
    }

    $document = $factory->create(['document_number' => $number]);
    PropertyDocumentLines::factory()->for($document, 'document')->create();

    return $document;
}

/**
 * @param  list<int>  $ids
 */
function getBatchPdf(string $type, array $ids): TestResponse
{
    return test()->get(route('property-management.documents.batch-pdf', ['type' => $type, 'ids' => implode(',', $ids)]));
}

it('streams the numbered documents of the requested type inline, in the order of the ids', function (PropertyDocumentType $type, PropertyDocumentType $otherType, string $prefix) {
    $this->actingAs(User::factory()->create());
    $this->travelTo('2026-11-27 09:05:07');
    $first = batchDocument($type, 'DOC-001');
    $second = batchDocument($type, 'DOC-002');
    $draft = batchDocument($type, null);
    $foreign = batchDocument($otherType, 'OTHER-001');

    // The PDF response carries no view, so capture what the view is given.
    $printed = null;
    View::composer('*', function ($view) use (&$printed) {
        if (array_key_exists('documents', $view->getData())) {
            $printed ??= collect($view->getData()['documents'])->pluck('document_number')->all();
        }
    });

    $response = getBatchPdf($type->value, [$second->id, $draft->id, $foreign->id, $first->id]);

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))
        ->toMatch('/^inline; filename="?'.$prefix.'-batch-2026-?11-?27[-_T]?09-?05-?07\.pdf"?$/')
        ->and($response->getContent())->toStartWith('%PDF')
        ->and($printed)->toBe(['DOC-002', 'DOC-001']);
})->with([
    'ICS' => [PropertyDocumentType::Ics, PropertyDocumentType::Par, 'ICS'],
    'PAR' => [PropertyDocumentType::Par, PropertyDocumentType::Ics, 'PAR'],
]);

it('returns 404 when no id is a numbered document of the type', function () {
    $this->actingAs(User::factory()->create());
    $draft = batchDocument(PropertyDocumentType::Ics, null);
    $par = batchDocument(PropertyDocumentType::Par, 'PAR-001');

    getBatchPdf('ics', [$draft->id, $par->id, 999999])->assertNotFound();
});

it('returns 404 for an unknown type or an empty list of ids', function (array $query) {
    $this->actingAs(User::factory()->create());
    $document = batchDocument(PropertyDocumentType::Ics, 'DOC-001');
    $query = array_map(fn (string $value) => str_replace('{id}', (string) $document->id, $value), $query);

    $this->get(route('property-management.documents.batch-pdf', $query))->assertNotFound();
})->with([
    'unknown type' => [['type' => 'ris', 'ids' => '{id}']],
    'missing type' => [['ids' => '{id}']],
    'empty ids' => [['type' => 'ics', 'ids' => '']],
    'missing ids' => [['type' => 'ics']],
]);

it('returns 422 for more than 50 ids', function () {
    $this->actingAs(User::factory()->create());
    $document = batchDocument(PropertyDocumentType::Ics, 'DOC-001');

    getBatchPdf('ics', [$document->id, ...range(1000, 1049)])->assertUnprocessable();
});

it('accepts exactly 50 ids', function () {
    $this->actingAs(User::factory()->create());
    $document = batchDocument(PropertyDocumentType::Ics, 'DOC-001');

    getBatchPdf('ics', [$document->id, ...range(1000, 1048)])->assertOk();
});

it('redirects a guest to the login page instead of serving the batch', function () {
    $document = batchDocument(PropertyDocumentType::Ics, 'DOC-001');

    getBatchPdf('ics', [$document->id])->assertRedirect(route('login'));
});

/**
 * The "Page x of y" footers in the PDF, in page order. Dompdf compresses its
 * content streams and writes the text of an embedded font as UTF-16.
 *
 * @return list<string>
 */
function pageFooters(string $pdf): array
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    $text = implode('', array_map(fn (string $stream) => (string) @gzuncompress($stream), $streams[1]));
    preg_match_all('/Page \d+ of \d+/', str_replace("\0", '', $text), $footers);

    return $footers[0];
}

it('numbers the pages of each document in the batch on its own', function () {
    $this->actingAs(User::factory()->create());
    $long = batchDocument(PropertyDocumentType::Ics, 'DOC-001');
    PropertyDocumentLines::factory()->count(39)->for($long, 'document')->create();
    $short = batchDocument(PropertyDocumentType::Ics, 'DOC-002');

    $footers = pageFooters(getBatchPdf('ics', [$long->id, $short->id])->assertOk()->getContent());

    $longPages = count($footers) - 1;
    expect($longPages)->toBeGreaterThan(1)
        ->and($footers)->toBe([
            ...array_map(fn (int $page) => "Page {$page} of {$longPages}", range(1, $longPages)),
            'Page 1 of 1',
        ]);
});

it('labels each page within its own document', function (array $startPages, int $totalPages, array $labels) {
    expect(PropertyDocumentPageFooter::pageLabels($startPages, $totalPages))->toBe($labels);
})->with([
    'several documents, one of them multi-page' => [[1, 2, 5], 5, [
        1 => 'Page 1 of 1',
        2 => 'Page 1 of 3',
        3 => 'Page 2 of 3',
        4 => 'Page 3 of 3',
        5 => 'Page 1 of 1',
    ]],
    'the last document runs to the end' => [[1, 2], 3, [1 => 'Page 1 of 1', 2 => 'Page 1 of 2', 3 => 'Page 2 of 2']],
]);

it('returns 422 only when the documents are over the batch line limit in total', function (int $overLimit, int $status) {
    $this->actingAs(User::factory()->create());
    $first = batchDocument(PropertyDocumentType::Ics, 'DOC-001');
    $second = batchDocument(PropertyDocumentType::Ics, 'DOC-002');
    // Each document already has one line.
    PropertyDocumentLines::factory()->count(PropertyDocumentList::MAX_BATCH_LINES - 2 + $overLimit)->for($second, 'document')->create();

    getBatchPdf('ics', [$first->id, $second->id])->assertStatus($status);
})->with([
    'exactly at the limit' => [0, 200],
    'one line over' => [1, 422],
]);

it('returns 429 while the same user already has a batch being prepared', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $document = batchDocument(PropertyDocumentType::Ics, 'DOC-001');
    $lock = Cache::lock("property-documents-batch-pdf:{$user->id}", 150);
    $lock->get();

    $this->actingAs($user);
    getBatchPdf('ics', [$document->id])->assertTooManyRequests();
    $this->actingAs($otherUser);
    getBatchPdf('ics', [$document->id])->assertOk();

    $lock->release();
    $this->actingAs($user);
    getBatchPdf('ics', [$document->id])->assertOk();
    // The render releases its own lock, so printing again is not blocked.
    getBatchPdf('ics', [$document->id])->assertOk();
});

it('changes and logs nothing when a batch is printed', function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo('2026-11-27 09:00:00');
    $document = batchDocument(PropertyDocumentType::Par, 'PAR-001');
    $snapshot = fn () => [
        PropertyDocuments::query()->orderBy('id')->get()->toArray(),
        PropertyDocumentLines::query()->orderBy('id')->get()->toArray(),
        AuditLogs::query()->count(),
    ];
    $before = $snapshot();
    $this->travel(1)->days();

    getBatchPdf('par', [$document->id])->assertOk();

    expect($snapshot())->toBe($before);
});

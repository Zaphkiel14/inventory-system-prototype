<?php

use App\Livewire\Requisitions\RequisitionList;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use App\Services\Property\RisBatch;
use App\Services\Property\RisDocument;
use Database\Factories\RequisitionItemsFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function securityRisRequisition(int $lines = 1): Requisitions
{
    $requisition = Requisitions::factory()->approved()->create();
    RequisitionItemsFactory::new()->count($lines)->for($requisition, 'requisition')->create();

    return $requisition;
}

dataset('ris list filters', ['all', 'pending', 'release']);

function securityRisList(string $status): Testable
{
    return Livewire::withoutLazyLoading()->test(RequisitionList::class)->set('status', $status);
}

test('a guest gets no batch, whatever the ids', function (array $query) {
    securityRisRequisition();

    $this->get(route('requisitions.ris-batch', $query))->assertRedirect(route('login'));
})->with([
    'a real id' => [['ids' => '1']],
    'no ids' => [[]],
    'array ids' => [['ids' => ['1']]],
]);

test('malformed batch ids are refused without a server error', function (string $query, int $status) {
    $this->actingAs(User::factory()->create());
    securityRisRequisition();

    $this->get(route('requisitions.ris-batch').'?'.$query)->assertStatus($status);
})->with([
    'array' => ['ids[]=1', 404],
    'nested array' => ['ids[a][b]=1', 404],
    'zero, negative and text' => ['ids=0,-1,abc', 404],
    'only commas' => ['ids='.str_repeat(',', 5000), 404],
    'null byte' => ['ids=%00', 404],
    'overflowing id' => ['ids=99999999999999999999999', 404],
    'exponent' => ['ids=1e400', 404],
    'sql text' => ['ids='.urlencode('0) OR 1=1 --'), 404],
    'thousands of ids' => ['ids='.implode(',', range(1, 3000)), 422],
]);

test('repeating or disguising ids neither bypasses the cap nor prints a requisition twice', function () {
    $this->actingAs(User::factory()->create());
    $id = securityRisRequisition()->id;
    $printed = null;
    View::composer('pdf.ris-batch', function ($view) use (&$printed) {
        $printed = $view->getData()['documents'];
    });

    $ids = implode(',', [...array_fill(0, 500, $id), " {$id} ", "0{$id}", "{$id}.9", "{$id}abc"]);

    $this->get(route('requisitions.ris-batch', ['ids' => $ids]))->assertOk();

    expect($printed)->toHaveCount(1);
});

test('the batch lock is released when rendering throws', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $requisition = securityRisRequisition();
    View::composer('pdf.ris-batch', fn () => throw new RuntimeException('render failed'));

    $this->get(route('requisitions.ris-batch', ['ids' => $requisition->id]))->assertServerError();

    expect(Cache::lock("ris-batch-pdf:{$user->id}", 5)->get())->toBeTrue();
});

test('a batch print runs no write query', function () {
    $this->actingAs(User::factory()->create());
    $requisition = securityRisRequisition();
    $writes = [];
    DB::listen(function ($query) use (&$writes) {
        if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });

    $this->get(route('requisitions.ris-batch', ['ids' => $requisition->id]))->assertOk();

    expect($writes)->toBe([]);
});

test('requester text is escaped in the batch print view', function () {
    $payload = '<img src="file:///etc/passwd"><script type="text/php">echo 1;</script>';
    $requisition = Requisitions::factory()->approved()
        ->withLine(InventoryItems::factory()->create(['name' => $payload]), 1)
        ->create([
            'purpose' => $payload,
            'requester_name' => $payload,
            'requester_position' => $payload,
            'office' => $payload,
            'division' => $payload,
        ]);

    $html = view('pdf.ris-batch', ['documents' => [RisDocument::for($requisition)]])->render();

    expect($html)->not->toContain('<img src="file:')->not->toContain('<script');
});

test('a tampered selection is reduced to real positive ids before printing', function (string $status) {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();
    $requisition = securityRisRequisition();

    securityRisList($status)
        ->set('selected', [
            -$requisition->id, 0, "{$requisition->id} OR 1=1", "-{$requisition->id}", 1.5, true, null,
            [$requisition->id], ['id' => $requisition->id], '99999999999999999999999',
        ])
        ->call('selectPage')
        ->call('clearSelection')
        ->set('selected', [[$requisition->id], '1 OR 1=1', -1, true])
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf')
        ->set('selected', [(string) $requisition->id, $requisition->id, '99999999999999999999999', ['x']])
        ->call('printSelected')
        ->assertHasNoErrors()
        ->assertDispatched('open-pdf', url: route('requisitions.ris-batch', ['ids' => (string) $requisition->id]));
})->with('ris list filters');

test('an oversized tampered selection cannot get past the cap', function (string $status) {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();
    $ids = collect(range(1, RisBatch::MAX_SELECTION + 1))->map(fn () => securityRisRequisition()->id)->all();

    securityRisList($status)
        ->set('selected', [...$ids, ...range(100000, 102000)])
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf')
        ->call('selectPage')
        ->assertCount('selected', RisBatch::MAX_SELECTION);
})->with('ris list filters');

test('internal helpers cannot be called from the browser', function (string $method) {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();

    Livewire::withoutLazyLoading()->test(RequisitionList::class)->call($method, [1]);
})->with([
    'select', 'warnWhenCut', 'selectedIds', 'listQuery', 'applyListSort', 'filteredStatuses', 'sanitizeStatus',
    'resetWindow', 'openFromAddress', 'loadReview', 'loadRelease', 'closeReview', 'forgetReviewing', 'forgetReleasing', 'forgetList',
])->throws(MethodNotFoundException::class);

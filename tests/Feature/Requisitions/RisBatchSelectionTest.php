<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\Requisitions;
use App\Models\User;
use App\Services\Property\RisBatch;
use Database\Factories\RequisitionItemsFactory;
use Illuminate\Support\Collection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    $this->actingAs(User::factory()->create());
});

/*
 * Each status filter that replaced a list page, with the status of the rows it
 * is given and whether it reads newest first.
 */
dataset('ris print lists', [
    'All' => ['all', RequisitionStatus::Pending, true],
    'Pending' => ['pending', RequisitionStatus::Pending, false],
    'To release' => ['release', RequisitionStatus::Approved, false],
    'Needs action' => ['action', RequisitionStatus::Pending, false],
]);

function risListPage(string $filter): Testable
{
    return Livewire::withoutLazyLoading()->test(RequisitionList::class)->set('status', $filter);
}

/**
 * Requisitions of one status, submitted one day apart, oldest first.
 *
 * @param  array<string, mixed>  $attributes
 * @return Collection<int, Requisitions>
 */
function risQueue(RequisitionStatus $status, int $count, array $attributes = []): Collection
{
    return collect(range(1, $count))->map(fn (int $day) => Requisitions::factory()->create([
        'status' => $status,
        'submitted_at' => now()->subDays($count - $day + 1),
        ...$attributes,
    ]));
}

/**
 * The selected ids as sorted integers (checkboxes send strings).
 *
 * @return list<int>
 */
function risSelection(Testable $page): array
{
    return collect($page->instance()->selected)->map(fn ($id) => (int) $id)->sort()->values()->all();
}

/**
 * The ids of the batch PDF the page asked the browser to open.
 */
function assertOpensRisBatch(Testable $page, array $ids): void
{
    $page->assertHasNoErrors()->assertDispatched('open-pdf', function (string $event, array $params) use ($ids) {
        parse_str((string) parse_url($params['url'], PHP_URL_QUERY), $query);

        return parse_url($params['url'], PHP_URL_PATH) === parse_url(route('requisitions.ris-batch'), PHP_URL_PATH)
            && $query === ['ids' => implode(',', $ids)];
    });
}

function assertSelectionLimitToast(Testable $page): void
{
    $page->assertDispatched('toast-show', fn (string $event, array $params) => $params['dataset']['variant'] === 'warning');
}

it('adds the requisitions on the current page to the selection', function (string $filter, RequisitionStatus $status, bool $newestFirst) {
    [$oldest, $middle, $newest] = risQueue($status, 3)->all();
    $onFirstPage = $newestFirst ? [$middle->id, $newest->id] : [$oldest->id, $middle->id];
    $earlier = $newestFirst ? $oldest->id : $newest->id;

    $page = risListPage($filter)
        ->set('perPage', 2)
        ->set('selected', [(string) $earlier])
        ->call('selectPage');

    expect(risSelection($page))->toBe(collect([$earlier, ...$onFirstPage])->sort()->values()->all())
        ->and($onFirstPage)->not->toContain($earlier);
})->with('ris print lists');

it('selects every requisition matching the search and status, across pages', function (string $filter, RequisitionStatus $status) {
    $matching = risQueue($status, 2, ['requester_name' => 'Zzqx Reyes']);
    risQueue($status, 1, ['requester_name' => 'Pedro Penduko']);
    // Cancelled requests are outside the status every list is filtered to here.
    risQueue(RequisitionStatus::Cancelled, 1, ['requester_name' => 'Zzqx Reyes']);

    $page = risListPage($filter)
        ->set('perPage', 1)
        // All would include the cancelled one, so narrow it to the rows' own status.
        ->set('status', $filter === 'all' ? $status->value : $filter)
        ->set('search', 'Zzqx')
        ->call('selectAllMatching');

    expect(risSelection($page))->toBe($matching->pluck('id')->all());
})->with('ris print lists');

it('caps select all matching at 50, keeping what was already selected, and says so', function (string $filter, RequisitionStatus $status) {
    $earlier = risQueue($status, 1, ['requester_name' => 'Pedro Penduko'])->first();
    risQueue($status, RisBatch::MAX_SELECTION, ['requester_name' => 'Zzqx Reyes']);

    $page = risListPage($filter)
        ->set('selected', [$earlier->id])
        ->set('search', 'Zzqx')
        ->call('selectAllMatching');

    expect(risSelection($page))->toHaveCount(RisBatch::MAX_SELECTION)->toContain($earlier->id);
    assertSelectionLimitToast($page);
})->with('ris print lists');

it('never takes the selection over 50 when select page adds to it', function (string $filter, RequisitionStatus $status) {
    $earlier = risQueue($status, RisBatch::MAX_SELECTION, ['requester_name' => 'Pedro Penduko'])->pluck('id')->all();
    risQueue($status, 1, ['requester_name' => 'Zzqx Reyes']);

    $page = risListPage($filter)
        ->set('selected', $earlier)
        ->set('search', 'Zzqx')
        ->call('selectPage');

    expect(risSelection($page))->toBe($earlier);
    assertSelectionLimitToast($page);
})->with('ris print lists');

it('keeps and prints a selection the current filters hide', function (string $filter, RequisitionStatus $status) {
    $requisition = risQueue($status, 1)->first();

    $page = risListPage($filter)
        ->set('selected', [$requisition->id])
        ->set('search', 'nothing matches this')
        ->call('printSelected');

    expect(risSelection($page))->toBe([$requisition->id]);
    assertOpensRisBatch($page, [$requisition->id]);
})->with('ris print lists');

it('prints the selection in the order the list is sorted, dropping ids that name nothing', function (string $filter, RequisitionStatus $status, bool $newestFirst) {
    [$oldest, $middle, $newest] = risQueue($status, 3)->all();
    $expected = [$oldest->id, $middle->id, $newest->id];

    $page = risListPage($filter)
        ->set('selected', [(string) $middle->id, 999999, 'abc', $newest->id, $oldest->id])
        ->call('printSelected');

    assertOpensRisBatch($page, $newestFirst ? array_reverse($expected) : $expected);
})->with('ris print lists');

it('prints newest first once the status filter turns the list into history', function (string $filter, RequisitionStatus $status) {
    [$older, $newer] = risQueue($status, 2)->all();

    $page = risListPage($filter)
        ->set('status', 'all')
        ->set('selected', [$older->id, $newer->id])
        ->call('printSelected');

    assertOpensRisBatch($page, [$newer->id, $older->id]);
})->with('ris print lists');

it('refuses to print an empty selection', function (string $filter) {
    risListPage($filter)
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf')
        ->set('selected', [999999])
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf');
})->with('ris print lists');

it('refuses to print more than 50 requisitions', function (string $filter, RequisitionStatus $status) {
    $ids = risQueue($status, RisBatch::MAX_SELECTION + 1)->pluck('id')->all();

    risListPage($filter)
        ->set('selected', $ids)
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->assertNotDispatched('open-pdf');
})->with('ris print lists');

it('prints only when the selected requisitions are within the line limit in total', function (string $filter, RequisitionStatus $status, bool $newestFirst, int $overLimit, bool $allowed) {
    [$first, $second] = risQueue($status, 2)->all();
    RequisitionItemsFactory::new()->for($first, 'requisition')->create();
    RequisitionItemsFactory::new()->count(RisBatch::MAX_LINES - 1 + $overLimit)->for($second, 'requisition')->create();

    $page = risListPage($filter)->set('selected', [$first->id, $second->id])->call('printSelected');

    if ($allowed) {
        $page->assertHasNoErrors()->assertDispatched('open-pdf');
    } else {
        $page->assertHasErrors('selected')->assertNotDispatched('open-pdf');
    }
})->with('ris print lists')->with([
    'exactly at the limit' => [0, true],
    'one line over' => [1, false],
]);

it('clears the selection and its error together', function (string $filter, RequisitionStatus $status) {
    $ids = risQueue($status, RisBatch::MAX_SELECTION + 1)->pluck('id')->all();

    $page = risListPage($filter)
        ->set('selected', $ids)
        ->call('printSelected')
        ->assertHasErrors('selected')
        ->call('clearSelection')
        ->assertHasNoErrors('selected');

    expect(risSelection($page))->toBe([]);
})->with('ris print lists');

<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Navigation\QueueBadges;
use App\Livewire\Requisitions\RequisitionList;
use App\Models\Requisitions;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    foreach (RequisitionStatus::cases() as $status) {
        Requisitions::factory()->create(['status' => $status]);
    }

    // A second releasable request, so the two queues have different sizes.
    Requisitions::factory()->approved()->create();
});

test('the badge counts every request that needs action', function () {
    $badge = Livewire::test(QueueBadges::class, ['queue' => 'requisitions']);

    // 1 pending, 2 approved and 1 partially issued.
    expect($badge->instance()->count)->toBe(4);
});

test('a badge recounts on each workflow event', function (string $event) {
    $badge = Livewire::test(QueueBadges::class, ['queue' => 'requisitions']);
    Requisitions::factory()->pending()->create();

    $badge->dispatch($event);

    expect($badge->instance()->count)->toBe(5);
})->with(['request-submitted', 'request-reviewed', 'request-cancelled', 'stock-issued', 'requisition-closed']);

test('cancelling a request tells the badges to recount', function () {
    $requisition = Requisitions::factory()->pending()->create(['user_id' => auth()->id()]);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->call('cancel', $requisition->id)
        ->assertDispatched('request-cancelled');
});

test('the sidebar carries the requisitions badge', function () {
    $this->get(route('requisitions.index'))
        ->assertOk()
        ->assertSee('wire:name="navigation.queue-badges"', false);
});

test('the sidebar badge shows the count the feeder stores', function () {
    Livewire::withoutLazyLoading()->test(QueueBadges::class, ['queue' => 'requisitions'])
        ->assertSeeHtml("Alpine.store('queue-requisitions', 4)");

    $this->get(route('requisitions.index'))
        ->assertSeeHtml("x-show=\"\$store['queue-requisitions'] > 0\"")
        ->assertSeeHtml("x-text=\"\$store['queue-requisitions']\"")
        ->assertSee('needing action');
});

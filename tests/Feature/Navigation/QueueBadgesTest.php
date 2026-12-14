<?php

use App\Enums\RequisitionStatus;
use App\Livewire\Navigation\QueueBadges;
use App\Livewire\Requisitions\Requests;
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

test('each badge counts its own queue', function (string $queue, int $expected) {
    $badge = Livewire::test(QueueBadges::class, ['queue' => $queue]);

    expect($badge->instance()->count)->toBe($expected);
})->with([
    'pending approvals' => ['approvals', 1],
    'releasable requests' => ['issuances', 3],
]);

test('a badge recounts on each workflow event', function (string $event) {
    $badge = Livewire::test(QueueBadges::class, ['queue' => 'approvals']);
    Requisitions::factory()->pending()->create();

    $badge->dispatch($event);

    expect($badge->instance()->count)->toBe(2);
})->with(['request-submitted', 'request-reviewed', 'request-cancelled', 'stock-issued', 'requisition-closed']);

test('cancelling a request tells the badges to recount', function () {
    $requisition = Requisitions::factory()->pending()->create(['user_id' => auth()->id()]);

    Livewire::withoutLazyLoading()->test(Requests::class)
        ->call('cancel', $requisition->id)
        ->assertDispatched('request-cancelled');
});

test('the sidebar carries both badges', function () {
    $this->get(route('requisitions.approvals'))
        ->assertOk()
        ->assertSee('wire:name="navigation.queue-badges"', false);
});

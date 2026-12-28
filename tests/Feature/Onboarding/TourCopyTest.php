<?php

use App\Livewire\Onboarding\Tour;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->needsOnboarding()->create();
    fakeAreaHierarchy();
});

test('the receiving step uses the current wording', function () {
    Livewire::actingAs($this->user)->test(Tour::class, ['step' => 'receiving'])
        ->assertSee('Delivery status')
        ->assertSee('Receive Stock')
        ->assertDontSee('New receipt');
});

test('the inventory stock step explains cards or table', function () {
    Livewire::actingAs($this->user)->test(Tour::class, ['step' => 'stocks'])
        ->assertSee('Cards or table')
        ->assertSeeHtml('data-tour="stocks.layout"');
});

test('steps that describe several columns spotlight all of them', function (string $step, string $anchor, string $through) {
    Livewire::actingAs($this->user)->test(Tour::class, ['step' => $step])
        ->assertSeeHtml('data-tour="'.$anchor.'"')
        ->assertSeeHtml('data-tour="'.$through.'"')
        ->assertSee($through.'\\u0022', false);
})->with([
    'committed and free' => ['stock-monitoring', 'stock-monitoring.committed', 'stock-monitoring.free'],
    'quantity and balance' => ['transaction-history', 'transaction-history.quantity', 'transaction-history.balance'],
    'expected, actual and variance' => ['stock-reconciliation', 'stock-reconciliation.expected', 'stock-reconciliation.variance'],
    'previous, change and new' => ['adjustments', 'adjustments.previous', 'adjustments.new'],
]);

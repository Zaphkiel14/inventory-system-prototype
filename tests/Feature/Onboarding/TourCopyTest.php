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

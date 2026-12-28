<?php

use App\Livewire\Inventory\Receiving;
use App\Livewire\Inventory\ReceivingCreateForm;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('the dashboard offers Receive Stock, not New receipt', function () {
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('Receive Stock')
        ->assertDontSee('New receipt');
});

test('the receiving page and form say Receive Stock and Delivery status', function () {
    Livewire::withoutLazyLoading()->test(Receiving::class)->assertSee('Receive Stock')->assertDontSee('New receipt');

    Livewire::withoutLazyLoading()->test(ReceivingCreateForm::class)
        ->assertSee('Receive Stock')
        ->assertSee('Delivery status');
});

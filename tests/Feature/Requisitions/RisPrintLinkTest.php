<?php

use App\Livewire\Requisitions\RequisitionList;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    $this->actingAs(User::factory()->create());
});

it('links a pending request without an RIS number to its RIS printout under All', function () {
    $requisition = Requisitions::factory()->pending()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['request_number' => 'REQ-2026-0001']);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->set('status', 'all')
        ->assertSee(route('requisitions.ris', $requisition))
        ->assertSee('Print RIS for REQ-2026-0001');
});

it('links a pending request without an RIS number to its RIS printout under Pending', function () {
    $requisition = Requisitions::factory()->pending()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['request_number' => 'REQ-2026-0002']);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->set('status', 'pending')
        ->assertSee(route('requisitions.ris', $requisition))
        ->assertSee('Print RIS for REQ-2026-0002');
});

it('links an approved request to its RIS printout under To release', function () {
    $requisition = Requisitions::factory()->approved()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['ris_number' => '26102455']);

    Livewire::withoutLazyLoading()->test(RequisitionList::class)
        ->set('status', 'release')
        ->assertSee(route('requisitions.ris', $requisition));
});

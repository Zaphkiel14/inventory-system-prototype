<?php

use App\Livewire\Requisitions\Approvals;
use App\Livewire\Requisitions\Issuances;
use App\Livewire\Requisitions\Requests;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    $this->actingAs(User::factory()->create());
});

it('links a pending request without an RIS number to its RIS printout on the Requests page', function () {
    $requisition = Requisitions::factory()->pending()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['request_number' => 'REQ-2026-0001']);

    Livewire::withoutLazyLoading()->test(Requests::class)
        ->assertSee(route('requisitions.ris', $requisition))
        ->assertSee('Print RIS for REQ-2026-0001');
});

it('links a pending request without an RIS number to its RIS printout on the Approvals page', function () {
    $requisition = Requisitions::factory()->pending()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['request_number' => 'REQ-2026-0002']);

    Livewire::withoutLazyLoading()->test(Approvals::class)
        ->assertSee(route('requisitions.ris', $requisition))
        ->assertSee('Print RIS for REQ-2026-0002');
});

it('links an approved request to its RIS printout on the Issuances page', function () {
    $requisition = Requisitions::factory()->approved()
        ->withLine(InventoryItems::factory()->create(), 2)
        ->create(['ris_number' => '26102455']);

    Livewire::withoutLazyLoading()->test(Issuances::class)
        ->assertSee(route('requisitions.ris', $requisition));
});

<?php

use App\Livewire\Portal\RequestForm;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    RateLimiter::clear('public-request:127.0.0.1');
    $this->paper = InventoryItems::factory()->create(['name' => 'A4 Copy Paper', 'is_active' => true]);
});

it('tells the requester what is missing in plain words', function () {
    $page = Livewire::test(RequestForm::class)->call('review');

    expect($page->errors()->get('form.requester_name'))->toContain('Enter your name.')
        ->and($page->errors()->get('form.supervisor_name'))->toContain("Enter your supervisor's name.")
        ->and($page->errors()->get('form.administrative_area_id'))->toContain('Choose your requesting area.')
        ->and($page->errors()->get('form.purpose'))->toContain('Enter what the items are for.')
        ->and($page->errors()->get('form.items.0.inventory_item_id'))->toContain('Choose an item on line 1.')
        ->and($page->errors()->get('form.items.0.requested_qty'))->toContain('Enter a quantity on line 1.');
});

it('names the line number of a bad item row', function () {
    $page = Livewire::test(RequestForm::class)
        ->set('form.requester_name', 'Juan Dela Cruz')
        ->set('form.supervisor_name', 'Maria Santos')
        ->set('form.administrative_area_id', 11)
        ->set('form.purpose', 'Monthly supplies')
        ->set('form.items.0.inventory_item_id', $this->paper->id)
        ->set('form.items.0.requested_qty', 5)
        ->call('addItem')
        ->set('form.items.1.requested_qty', 0)
        ->call('review');

    expect($page->errors()->get('form.items.1.inventory_item_id'))->toContain('Choose an item on line 2.')
        ->and($page->errors()->get('form.items.1.requested_qty'))->toContain('Enter a quantity of at least 1 on line 2.');
});

it('keeps the duplicate item message', function () {
    $page = Livewire::test(RequestForm::class)
        ->set('form.requester_name', 'Juan')
        ->set('form.supervisor_name', 'Maria')
        ->set('form.administrative_area_id', 11)
        ->set('form.purpose', 'Supplies')
        ->set('form.items.0.inventory_item_id', $this->paper->id)
        ->set('form.items.0.requested_qty', 1)
        ->call('addItem')
        ->set('form.items.1.inventory_item_id', $this->paper->id)
        ->set('form.items.1.requested_qty', 1)
        ->call('review');

    expect(collect($page->errors()->all())->implode(' '))->toContain('This item is already on another line.');
});

it('uses plain labels and explains what happens without an email', function () {
    Livewire::test(RequestForm::class)
        ->assertSee('Your name')
        ->assertSee("Immediate supervisor's name")
        ->assertSee('Without an email, your tracking number is the only way to follow the request.', false);
});

it('marks the requesting area and item selects invalid when they have an error', function () {
    $clean = Livewire::test(RequestForm::class)->html();
    expect($clean)->not->toContain('aria-invalid="true"');

    $page = Livewire::test(RequestForm::class)->call('review');

    expect(substr_count($page->html(), 'aria-invalid="true"'))->toBeGreaterThanOrEqual(2);
});

it('marks the request form so focus moves to the first invalid field after a failed review', function () {
    Livewire::test(RequestForm::class)->assertSeeHtml('data-focus-first-invalid="review"');
});

it('survives tampered item rows and reports them as blank lines', function (array $items) {
    $page = Livewire::test(RequestForm::class)
        ->set('form.requester_name', 'Juan Dela Cruz')
        ->set('form.supervisor_name', 'Maria Santos')
        ->set('form.administrative_area_id', 11)
        ->set('form.purpose', 'Monthly supplies')
        ->set('form.items', $items)
        ->call('review')
        ->assertOk();

    expect($page->errors()->get('form.items.0.inventory_item_id'))->toContain('Choose an item on line 1.')
        ->and($page->errors()->get('form.items.0.requested_qty'))->toContain('Enter a quantity on line 1.')
        ->and(Requisitions::count())->toBe(0);

    $page->call('submit')->assertOk();

    expect(Requisitions::count())->toBe(0);
})->with([
    'string-keyed blank row' => [['abc' => ['inventory_item_id' => '', 'requested_qty' => '']]],
    'non-array row' => [[0 => 'x']],
]);

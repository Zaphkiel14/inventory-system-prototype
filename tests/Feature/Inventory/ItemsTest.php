<?php

use App\Livewire\Inventory\Items;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    $this->item = InventoryItems::factory()->create([
        'item_code' => 'ITM-0042',
        'name' => 'Bond Paper A4',
        'unit' => 'ream',
        'requires_expiry' => false,
        'minimum_stock' => 5,
        'reorder_level' => 12,
        'is_active' => true,
    ]);

    $office = InventoryCategories::create(['name' => 'Test Office', 'description' => 'Paper, pens and folders.', 'is_active' => true]);
    $printing = InventoryCategories::create(['name' => 'Test Printing', 'description' => 'Toner and printing paper.', 'is_active' => false]);
    $this->item->inventoryCategory()->sync([$office->id, $printing->id]);

    InventoryBatches::factory()->create(['inventory_item_id' => $this->item->id, 'received_qty' => 30, 'remaining_qty' => 30, 'expiration_date' => null]);
    InventoryBatches::factory()->create(['inventory_item_id' => $this->item->id, 'received_qty' => 10, 'remaining_qty' => 0, 'expiration_date' => null]);
});

test('the item menu offers a view action', function () {
    Livewire::withoutLazyLoading()->test(Items::class)
        ->assertSee('View')
        ->assertSeeHtml('$wire.view('.$this->item->id.')"');
});

test('viewing an item opens a modal with all its details and categories', function () {
    Livewire::withoutLazyLoading()->test(Items::class)
        ->call('view', $this->item->id)
        ->assertSet('viewingId', $this->item->id)
        ->assertDispatched('modal-show', name: 'view-item')
        ->assertSee('ITM-0042')
        ->assertSee('Bond Paper A4')
        ->assertSee('FIFO')
        ->assertSee('Minimum Stock')
        ->assertSee('Reorder Level')
        ->assertSee('Test Office')
        ->assertSee('Paper, pens and folders.')
        ->assertSee('Test Printing')
        ->assertSee('Categories')
        ->assertSee('2 batches received in total')
        ->tap(function ($page) {
            $viewed = $page->instance()->viewing;

            expect((int) $viewed->available_qty)->toBe(30)
                ->and($viewed->usable_batches_count)->toBe(1)
                ->and($viewed->inventory_batches_count)->toBe(2)
                ->and($viewed->inventoryCategory->pluck('name')->all())->toBe(['Test Office', 'Test Printing']);
        });
});

test('edit from the details modal hands the item to the edit modal', function () {
    Livewire::withoutLazyLoading()->test(Items::class)
        ->call('view', $this->item->id)
        ->call('editViewing')
        ->assertDispatched('modal-close', name: 'view-item')
        ->assertDispatched('edit-inventory-item', itemId: $this->item->id);
});

test('a tampered sort column or direction still renders the item list', function (string $property, string $value) {
    Livewire::withoutLazyLoading()->test(Items::class)
        ->set($property, $value)
        ->assertOk()
        ->assertSee('Bond Paper A4');
})->with([
    'direction' => ['sortDirection', 'desc; drop table inventory_items'],
    'column' => ['sortBy', 'name; drop table inventory_items'],
]);

test('the status and category filters narrow the list and clear together', function () {
    $category = InventoryCategories::create(['name' => 'Test Filtered', 'description' => null, 'is_active' => true]);
    $retired = InventoryItems::factory()->create(['name' => 'Retired Stapler', 'is_active' => false]);
    $retired->inventoryCategory()->sync([$category->id]);

    Livewire::withoutLazyLoading()->test(Items::class)
        ->set('status', 'active')
        ->assertSee('Bond Paper A4')
        ->assertDontSee('Retired Stapler')
        ->set('status', 'inactive')
        ->assertSee('Retired Stapler')
        ->assertDontSee('Bond Paper A4')
        ->set('status', '')
        ->set('category', $category->id)
        ->assertSee('Retired Stapler')
        ->assertDontSee('Bond Paper A4')
        ->set('search', 'nothing like this')
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('status', '')
        ->assertSet('category', null)
        ->assertSee('Retired Stapler')
        ->assertSee('Bond Paper A4');
});

test('an empty list says whether the filters or the catalogue is empty', function () {
    Livewire::withoutLazyLoading()->test(Items::class)
        ->set('search', 'nothing like this')
        ->assertSee('No items match your filters')
        ->assertDontSee('No items yet');

    InventoryBatches::query()->delete();
    InventoryItems::query()->delete();

    Livewire::withoutLazyLoading()->test(Items::class)
        ->assertSee('No items yet')
        ->assertDontSee('No items match your filters');
});

test('the item list carries usable stock, ignoring expired batches', function () {
    InventoryBatches::factory()->create(['inventory_item_id' => $this->item->id, 'received_qty' => 7, 'remaining_qty' => 7, 'expiration_date' => today()->subDay()]);

    $listed = Livewire::withoutLazyLoading()->test(Items::class)->instance()->items->firstWhere('id', $this->item->id);

    expect((int) $listed->available_qty)->toBe(30);
});

test('the item list can be sorted by current stock', function (string $direction, array $expected) {
    $empty = InventoryItems::factory()->create(['name' => 'Aardvark Folder']);

    $items = Livewire::withoutLazyLoading()->test(Items::class)
        ->set('sortBy', 'available_qty')
        ->set('sortDirection', $direction)
        ->instance()
        ->items;

    $names = ['Bond Paper A4' => $this->item->id, 'Aardvark Folder' => $empty->id];

    expect($items->pluck('id')->all())->toBe(array_map(fn (string $name) => $names[$name], $expected));
})->with([
    'ascending' => ['asc', ['Aardvark Folder', 'Bond Paper A4']],
    'descending' => ['desc', ['Bond Paper A4', 'Aardvark Folder']],
]);

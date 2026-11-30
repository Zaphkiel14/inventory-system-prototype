<?php

use App\Livewire\Inventory\Categories;
use App\Livewire\Inventory\CategoryCreateForm;
use App\Models\InventoryCategories;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('a tampered sort column or direction still renders the category list', function (string $property, string $value) {
    InventoryCategories::create(['name' => 'Test Office Supplies', 'description' => 'Paper and pens.', 'is_active' => true]);

    Livewire::withoutLazyLoading()->test(Categories::class)
        ->set($property, $value)
        ->assertOk()
        ->assertSee('Test Office Supplies');
})->with([
    'direction' => ['sortDirection', 'desc; drop table inventory_categories'],
    'column' => ['sortBy', 'name; drop table inventory_categories'],
]);

test('a category can be created with only a name and stores no description', function () {
    Livewire::test(CategoryCreateForm::class)
        ->set('form.name', 'Test Cleaning Supplies')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('inventory-category-created');

    $this->assertDatabaseHas('inventory_categories', [
        'name' => 'Test Cleaning Supplies',
        'description' => null,
    ]);
});

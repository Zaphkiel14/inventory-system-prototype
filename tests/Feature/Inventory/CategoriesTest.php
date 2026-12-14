<?php

use App\Livewire\Inventory\Categories;
use App\Livewire\Inventory\CategoryCreateForm;
use App\Livewire\Inventory\CategoryEditForm;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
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

test('a category can be edited', function () {
    $category = InventoryCategories::factory()->create(['name' => 'Test Old Name', 'description' => 'Old words.']);

    Livewire::test(CategoryEditForm::class)
        ->call('edit', $category->id)
        ->assertSet('form.name', 'Test Old Name')
        ->assertSet('form.description', 'Old words.')
        ->set('form.name', 'Test New Name')
        ->set('form.description', '   ')
        ->call('update')
        ->assertHasNoErrors()
        ->assertDispatched('inventory-category-updated');

    expect($category->fresh()->only('name', 'description'))->toBe(['name' => 'Test New Name', 'description' => null]);
});

test('editing a category validates the name', function (string $name, string $rule) {
    $category = InventoryCategories::factory()->create(['name' => 'Test Kept Name']);

    Livewire::test(CategoryEditForm::class)
        ->call('edit', $category->id)
        ->set('form.name', $name)
        ->call('update')
        ->assertHasErrors(['form.name' => $rule])
        ->assertNotDispatched('inventory-category-updated');

    expect($category->fresh()->name)->toBe('Test Kept Name');
})->with([
    'blank' => ['', 'required'],
    'too long' => [str_repeat('a', 256), 'max'],
]);

test('a category can be deactivated and activated again, keeping its items', function () {
    $category = InventoryCategories::factory()->create(['is_active' => true]);
    $item = InventoryItems::factory()->create();
    $item->inventoryCategory()->sync([$category->id]);

    $page = Livewire::withoutLazyLoading()->test(Categories::class);

    $page->call('toggleActive', $category->id);

    expect($category->fresh()->is_active)->toBeFalsy()
        ->and($item->inventoryCategory()->whereKey($category->id)->exists())->toBeTrue();

    $page->call('toggleActive', $category->id);

    expect($category->fresh()->is_active)->toBeTruthy();
});

test('an empty list says whether the search or the catalogue is empty', function () {
    InventoryCategories::query()->delete();

    Livewire::withoutLazyLoading()->test(Categories::class)
        ->assertSee('No categories yet')
        ->set('search', 'nothing like this')
        ->assertSee('No categories match your filters')
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSee('No categories yet');
});

test('each category offers edit and deactivate actions', function () {
    $category = InventoryCategories::factory()->create(['name' => 'Test Menu', 'is_active' => true]);

    Livewire::withoutLazyLoading()->test(Categories::class)
        ->assertSeeHtml('aria-label="Actions for Test Menu"')
        ->assertSeeHtml('toggleActive('.$category->id.')');
});

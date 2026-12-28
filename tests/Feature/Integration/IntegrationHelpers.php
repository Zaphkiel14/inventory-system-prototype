<?php

use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Support\IntegrationSettings;

/**
 * Point the ICT setting at a fresh category, so tests don't depend on the seeded one.
 */
function ictCategory(string $name = 'ICT Equipment'): InventoryCategories
{
    $category = InventoryCategories::factory()->create(['name' => $name.' '.fake()->unique()->numerify('###'), 'is_active' => true]);
    IntegrationSettings::setIctCategoryId($category->id);
    cache()->flush();

    return $category;
}

/**
 * An item filed only under $category (no random categories from the factory).
 */
function itemIn(InventoryCategories $category, array $attributes = []): InventoryItems
{
    $item = InventoryItems::factory()->property()->create($attributes);
    $item->inventoryCategory()->sync([$category->id]);

    return $item;
}

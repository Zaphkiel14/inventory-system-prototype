<?php

namespace Database\Seeders;

use App\Models\InventoryCategories;
use App\Support\IntegrationSettings;
use Illuminate\Database\Seeder;

class InventoryCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        // The migration creates the ICT category; this keeps it if it was removed.
        if (IntegrationSettings::ictCategoryId() === null || ! InventoryCategories::query()->whereKey(IntegrationSettings::ictCategoryId())->exists()) {
            IntegrationSettings::setIctCategoryId(InventoryCategories::query()->firstOrCreate(
                ['name' => 'ICT Equipment'],
                ['description' => 'Computers, printers and other ICT equipment shared with the PMSS integration.', 'is_active' => true],
            )->id);
        }

        InventoryCategories::factory()->count(10)->create();
    }
}

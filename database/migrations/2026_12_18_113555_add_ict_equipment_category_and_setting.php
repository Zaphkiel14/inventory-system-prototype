<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Creates the "ICT Equipment" category the PMSS feed reads from, remembers
 * its id in settings (`integrations.ict_category_id`, so the feed never
 * depends on the name), and files existing property items (is_property) named laptop, desktop,
 * computer or printer under it. Consumables such as ink cartridges are left out.
 */
return new class extends Migration
{
    private const KEY = 'integrations.ict_category_id';

    public function up(): void
    {
        $now = now();

        $categoryId = DB::table('inventory_categories')->where('name', 'ICT Equipment')->value('id')
            ?? DB::table('inventory_categories')->insertGetId([
                'name' => 'ICT Equipment',
                'description' => 'Computers, printers and other ICT equipment shared with the PMSS integration.',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        DB::table('settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => json_encode((int) $categoryId), 'created_at' => $now, 'updated_at' => $now],
        );

        $itemIds = DB::table('inventory_items')
            ->where(function ($query): void {
                foreach (['laptop', 'desktop', 'computer', 'printer'] as $word) {
                    $query->orWhere('name', 'like', "%{$word}%");
                }
            })
            ->where('is_property', true)
            ->whereNotIn('id', DB::table('inventory_category_item')
                ->where('inventory_category_id', $categoryId)
                ->select('inventory_item_id'))
            ->pluck('id');

        foreach ($itemIds->chunk(500) as $chunk) {
            DB::table('inventory_category_item')->insert($chunk->map(fn ($id) => [
                'inventory_item_id' => $id,
                'inventory_category_id' => $categoryId,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }

    public function down(): void
    {
        $categoryId = DB::table('settings')->where('key', self::KEY)->value('value');

        if ($categoryId !== null) {
            DB::table('inventory_category_item')->where('inventory_category_id', (int) json_decode((string) $categoryId))->delete();
        }

        DB::table('settings')->where('key', self::KEY)->delete();
        // The category row stays: it may have been renamed or used since.
    }
};

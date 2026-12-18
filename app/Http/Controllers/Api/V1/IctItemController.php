<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryItems;
use App\Support\IntegrationSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Items filed under the ICT category (found by the saved category id, not its name).
 */
class IctItemController extends Controller
{
    public function index(): JsonResponse
    {
        $items = InventoryItems::query()
            ->whereIn('id', self::ictItemIds())
            ->orderBy('id')
            ->select(['id', 'item_code', 'name'])
            ->paginate(100)
            ->through(fn (InventoryItems $item): array => [
                'id' => $item->id,
                'item_code' => $item->item_code,
                'name' => $item->name,
            ]);

        return response()->json($items);
    }

    /**
     * Subquery of the item ids in the ICT category (none when it isn't set up).
     */
    public static function ictItemIds(): Builder
    {
        return DB::table('inventory_category_item')
            ->where('inventory_category_id', IntegrationSettings::ictCategoryId() ?? 0)
            ->select('inventory_item_id');
    }
}

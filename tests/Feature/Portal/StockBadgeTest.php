<?php

use App\Livewire\Portal\RequestForm;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportComputed\CannotCallComputedDirectlyException;
use Livewire\Livewire;

beforeEach(function () {
    fakeAreaHierarchy();
    $this->travelTo('2026-12-28 10:00:00');
    $this->item = InventoryItems::factory()->create([
        'name' => 'Surgical Gloves', 'unit' => 'Box', 'is_active' => true,
        'minimum_stock' => 10, 'reorder_level' => 20,
    ]);
});

function stockBadgeFor(InventoryItems $item): array
{
    return Livewire::test(RequestForm::class)->get('stockBadges')[$item->id];
}

it('colours the badge by how the usable stock compares to the thresholds', function (int $quantity, string $color, string $level) {
    if ($quantity > 0) {
        InventoryBatches::factory()->create([
            'inventory_item_id' => $this->item->id, 'remaining_qty' => $quantity, 'expiration_date' => null,
        ]);
    }

    expect(stockBadgeFor($this->item))->toBe([
        'text' => "{$quantity} x Box available",
        'color' => $color,
        'level' => $level,
    ]);
})->with([
    'none' => [0, 'red', 'Out of stock'],
    'below minimum' => [1, 'orange', 'Critical'],
    'at minimum' => [10, 'orange', 'Critical'],
    'above minimum' => [11, 'amber', 'Reorder'],
    'at reorder level' => [20, 'amber', 'Reorder'],
    'above reorder level' => [21, 'green', 'Healthy'],
]);

it('leaves expired stock out', function () {
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id, 'remaining_qty' => 8, 'expiration_date' => null,
    ]);
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id, 'remaining_qty' => 500, 'expiration_date' => today()->subDay(),
    ]);

    expect(stockBadgeFor($this->item))->toMatchArray(['text' => '8 x Box available', 'level' => 'Critical']);
});

it('goes by the live stock, not the status stored on the item', function () {
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id, 'remaining_qty' => 50, 'expiration_date' => null,
    ]);
    DB::table('inventory_items')->where('id', $this->item->id)->update(['stock_status' => 'out']);

    expect(stockBadgeFor($this->item))->toMatchArray(['color' => 'green', 'level' => 'Healthy']);
});

it('shows the badge for a chosen item without exposing the thresholds', function () {
    $this->item->update(['minimum_stock' => 7391, 'reorder_level' => 8273]);
    InventoryBatches::factory()->create([
        'inventory_item_id' => $this->item->id, 'remaining_qty' => 1234, 'expiration_date' => null,
    ]);

    $page = Livewire::test(RequestForm::class)
        ->set('form.items.0.inventory_item_id', $this->item->id)
        ->assertSee('1,234 x Box available')
        // The chosen field draws its badge in the browser, one template per colour in use.
        ->assertSeeHtml('<template x-if="current?.badge?.color === \'orange\'">');

    foreach ([$page->html(), $this->get(route('home'))->assertOk()->getContent()] as $content) {
        expect($content)->not->toContain('minimum_stock', 'reorder_level', '7391', '7,391', '8273', '8,273');
    }
});

it('has no badge for an inactive item', function () {
    $inactive = InventoryItems::factory()->create(['is_active' => false]);

    expect(Livewire::test(RequestForm::class)->get('stockBadges'))
        ->toHaveKey($this->item->id)
        ->not->toHaveKey($inactive->id);
});

it('refuses to work out badges for the browser', function (string $method, string $exception) {
    expect(fn () => Livewire::test(RequestForm::class)->call($method, $this->item->id))->toThrow($exception);
})->with([
    'the old method' => ['stockBadge', MethodNotFoundException::class],
    'the computed map' => ['stockBadges', CannotCallComputedDirectlyException::class],
]);

<?php

use App\Livewire\Inventory\Stocks;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\User;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    $this->category = InventoryCategories::create(['name' => 'Layout Cat', 'description' => 'x', 'is_active' => true]);
    $this->bleach = InventoryItems::factory()->create(['name' => 'Bleach 1L', 'is_active' => true]);
    $this->bleach->inventoryCategory()->sync([$this->category->id]);
    $this->paper = InventoryItems::factory()->create(['name' => 'Bond Paper', 'is_active' => true]);
    $this->paper->inventoryCategory()->sync([InventoryCategories::create(['name' => 'Other Cat', 'description' => 'y', 'is_active' => true])->id]);

    foreach (range(1, 12) as $n) {
        InventoryBatches::factory()->create([
            'inventory_item_id' => $n <= 6 ? $this->bleach->id : $this->paper->id,
            'batch_number' => sprintf('LAY-%02d', $n),
            'expiration_date' => null,
        ]);
    }
});

test('stocks default to the cards layout', function () {
    $page = Livewire::withoutLazyLoading()->test(Stocks::class)->assertSet('layout', 'cards');

    expect($page->instance()->pageSize())->toBe(9);
});

test('switching to the table layout queues the cookie, changes the page size and resets the page', function () {
    $page = Livewire::withoutLazyLoading()->test(Stocks::class)
        ->call('setPage', 2)
        ->set('layout', 'table')
        ->assertSet('layout', 'table')
        ->assertSet('paginators.page', 1);

    expect($page->instance()->pageSize())->toBe(15)
        ->and(Cookie::queued(Stocks::LAYOUT_COOKIE)?->getValue())->toBe('table');
});

test('switching back to cards queues the cards cookie', function () {
    Livewire::withoutLazyLoading()->test(Stocks::class)->set('layout', 'table')->set('layout', 'cards');

    expect(Cookie::queued(Stocks::LAYOUT_COOKIE)?->getValue())->toBe('cards');
});

test('cards page nine batches and the table pages fifteen', function () {
    $cards = Livewire::withoutLazyLoading()->test(Stocks::class);
    expect($cards->instance()->batches->count())->toBe(9);

    $table = Livewire::withoutLazyLoading()->test(Stocks::class)->set('layout', 'table');
    expect($table->instance()->batches->count())->toBe(12);
});

test('a returning browser with the table cookie gets the table', function () {
    Livewire::withoutLazyLoading()->withCookie(Stocks::LAYOUT_COOKIE, 'table')->test(Stocks::class)
        ->assertSet('layout', 'table');
});

test('an invalid cookie value falls back to cards', function (string $value) {
    Livewire::withoutLazyLoading()->withCookie(Stocks::LAYOUT_COOKIE, $value)->test(Stocks::class)
        ->assertSet('layout', 'cards');
})->with(['unknown word' => 'grid', 'empty' => '', 'script' => '<script>alert(1)</script>']);

test('an invalid layout value set from the client falls back to cards and is not stored', function () {
    Livewire::withoutLazyLoading()->test(Stocks::class)
        ->set('layout', 'grid')
        ->assertSet('layout', 'cards');

    expect(Cookie::queued(Stocks::LAYOUT_COOKIE)?->getValue())->toBe('cards');
});

test('filters keep working in the table layout', function () {
    $page = Livewire::withoutLazyLoading()->test(Stocks::class)
        ->set('category', $this->category->id)
        ->set('layout', 'table')
        ->assertSee('LAY-01')
        ->assertDontSee('LAY-07');

    expect($page->instance()->batches->count())->toBe(6);

    $page->set('category', null)->set('search', 'LAY-09')
        ->assertSee('LAY-09')
        ->assertDontSee('LAY-01');
});

test('the page offers a Cards / Table switch', function () {
    Livewire::withoutLazyLoading()->test(Stocks::class)
        ->assertSee('View as', false)
        ->assertSee('Cards')
        ->assertSee('Table');
});

test('the table layout lists the batch columns and the cards layout does not', function () {
    $cards = Livewire::withoutLazyLoading()->test(Stocks::class)->html();
    $table = Livewire::withoutLazyLoading()->test(Stocks::class)->set('layout', 'table')->html();

    expect($cards)->not->toContain('Batch / lot')
        ->and($table)->toContain('Batch / lot')->toContain('Remaining')->toContain('Expiry')->toContain('Location')->toContain('LAY-01');
});

test('the adjust link is the same in both layouts, with expiry write-off for expired batches', function () {
    $expired = InventoryBatches::factory()->create([
        'inventory_item_id' => $this->bleach->id,
        'batch_number' => 'LAY-EXP',
        'expiration_date' => today()->subDay(),
        'remaining_qty' => 5,
    ]);
    $fresh = InventoryBatches::factory()->create([
        'inventory_item_id' => $this->bleach->id,
        'batch_number' => 'LAY-OK',
        'expiration_date' => null,
        'remaining_qty' => 5,
    ]);

    $expiredLink = e(route('inventory.adjustments', ['batch' => $expired->id, 'adjust_type' => 'expiry_write_off']));
    $freshLink = e(route('inventory.adjustments', ['batch' => $fresh->id]));

    foreach (['cards', 'table'] as $layout) {
        Livewire::withoutLazyLoading()->test(Stocks::class)
            ->set('layout', $layout)
            ->set('search', 'LAY-EXP')
            ->assertSeeHtml($expiredLink)
            ->set('search', 'LAY-OK')
            ->assertSeeHtml($freshLink);
    }
});

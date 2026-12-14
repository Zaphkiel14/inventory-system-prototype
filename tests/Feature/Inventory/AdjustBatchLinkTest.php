<?php

use App\Enums\AdjustmentType;
use App\Livewire\Inventory\AdjustmentCreateForm;
use App\Livewire\Inventory\Stocks;
use App\Livewire\Monitoring\ExpirationMonitoring;
use App\Livewire\Monitoring\StockDetail;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\StorageLocations;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    InventoryCategories::factory()->create();

    $this->item = InventoryItems::factory()->create(['name' => 'Alcohol 70%', 'requires_expiry' => true, 'is_active' => true]);
    $this->location = StorageLocations::factory()->create();
});

function adjustableBatch(int $quantity = 20, array $attributes = []): InventoryBatches
{
    return InventoryBatches::factory()->create([
        'inventory_item_id' => test()->item->id,
        'storage_location_id' => test()->location->id,
        'received_qty' => $quantity,
        'remaining_qty' => $quantity,
        ...$attributes,
    ]);
}

/** The new-adjustment form as the page loads it with these query values. */
function adjustFromLink(array $query): Testable
{
    return Livewire::withQueryParams($query)->test(AdjustmentCreateForm::class);
}

test('a batch link opens the form with that batch chosen', function () {
    $batch = adjustableBatch(20, ['batch_number' => 'BAT-PICK-ME']);

    adjustFromLink(['batch' => (string) $batch->id])
        ->assertSet('form.batch_id', (string) $batch->id)
        ->assertDispatched('modal-show', name: 'create-adjustment')
        ->assertSee('BAT-PICK-ME');
});

test('a batch older than the picker limit is still offered', function () {
    $old = adjustableBatch(20, ['batch_number' => 'BAT-ANCIENT', 'received_at' => now()->subYears(2), 'created_at' => now()->subYears(2)]);

    foreach (range(1, AdjustmentCreateForm::BATCH_LIMIT + 1) as $n) {
        adjustableBatch(5);
    }

    adjustFromLink(['batch' => (string) $old->id])
        ->assertSet('form.batch_id', (string) $old->id)
        ->assertSee('BAT-ANCIENT');
});

test('a missing, junk or unknown batch leaves a normal, closed form', function (array $query) {
    adjustableBatch();

    adjustFromLink($query)
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSet('form.batch_id', '')
        ->assertNotDispatched('modal-show', name: 'create-adjustment');
})->with([
    'no batch' => [[]],
    'unknown' => [['batch' => '999999']],
    'text' => [['batch' => 'abc']],
    'negative' => [['batch' => '-1']],
    'array' => [['batch' => ['1']]],
    'type alone' => [['adjust_type' => 'damage']],
]);

test('an expiry link preselects the write-off and fills the whole quantity in', function () {
    $batch = adjustableBatch(12, ['expiration_date' => today()->subDay()]);

    adjustFromLink(['batch' => (string) $batch->id, 'adjust_type' => 'expiry_write_off'])
        ->assertSet('form.type', AdjustmentType::ExpiryWriteOff->value)
        ->assertSet('form.batch_id', (string) $batch->id)
        ->assertSet('form.quantity', '12');
});

test('an unknown adjustment type is ignored', function (mixed $type) {
    $batch = adjustableBatch();
    $default = Livewire::test(AdjustmentCreateForm::class)->get('form.type');

    adjustFromLink(['batch' => (string) $batch->id, 'adjust_type' => $type])
        ->assertSet('form.batch_id', (string) $batch->id)
        ->assertSet('form.type', $default);
})->with(['text' => ['bogus'], 'array' => [['damage']]]);

test('saving from a batch link writes the ledger row and the record stays permanent', function () {
    $batch = adjustableBatch(20);

    adjustFromLink(['batch' => (string) $batch->id, 'adjust_type' => 'damage'])
        ->set('form.quantity', 3)
        ->set('form.reason', 'Broken bottles')
        ->set('form.requested_by', 'Ana Requester')
        ->set('form.approved_by', 'Mark Supervisor')
        ->call('save')
        ->assertHasNoErrors();

    $adjustment = InventoryAdjustments::sole();
    $transaction = InventoryTransactions::sole();

    expect($batch->fresh()->remaining_qty)->toBe(17)
        ->and($transaction->quantity)->toBe(-3)
        ->and($transaction->balance_after)->toBe(17)
        ->and(fn () => $adjustment->update(['reason' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $adjustment->delete())->toThrow(LogicException::class);
});

test('a batch link does not bypass the form rules', function () {
    $batch = adjustableBatch(5);

    adjustFromLink(['batch' => (string) $batch->id, 'adjust_type' => 'damage'])
        ->set('form.quantity', 6)
        ->set('form.reason', 'Too many')
        ->set('form.requested_by', 'Ana Requester')
        ->set('form.approved_by', 'Mark Supervisor')
        ->call('save')
        ->assertHasErrors('form.quantity');

    expect($batch->fresh()->remaining_qty)->toBe(5)
        ->and(InventoryTransactions::count())->toBe(0);
});

test('the stock cards and expiration rows link to the adjustment form', function () {
    $usable = adjustableBatch(20, ['expiration_date' => today()->addDays(10)]);
    $expired = adjustableBatch(8, ['expiration_date' => today()->subDay()]);

    Livewire::withoutLazyLoading()->test(Stocks::class)
        ->assertSeeHtml(e(route('inventory.adjustments', ['batch' => $usable->id])));

    Livewire::withoutLazyLoading()->test(ExpirationMonitoring::class)
        ->assertSeeHtml(e(route('inventory.adjustments', ['batch' => $expired->id, 'adjust_type' => 'expiry_write_off'])));
});

test('an expired stock card links straight to the write-off', function () {
    $expired = adjustableBatch(8, ['expiration_date' => today()->subDay()]);

    Livewire::withoutLazyLoading()->test(Stocks::class)
        ->assertSeeHtml(e(route('inventory.adjustments', ['batch' => $expired->id, 'adjust_type' => 'expiry_write_off'])));
});

test('the stock monitoring batch table links to the adjustment form', function () {
    $usable = adjustableBatch(20, ['expiration_date' => today()->addDays(90)]);
    $expired = adjustableBatch(8, ['expiration_date' => today()->subDay()]);

    Livewire::withoutLazyLoading()->test(StockDetail::class, ['itemId' => $this->item->id])
        ->assertSeeHtml('href="'.e(route('inventory.adjustments', ['batch' => $usable->id])).'"')
        ->assertSeeHtml('href="'.e(route('inventory.adjustments', ['batch' => $expired->id, 'adjust_type' => 'expiry_write_off'])).'"');
});

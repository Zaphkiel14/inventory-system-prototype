<?php

use App\Console\Commands\SendExpiryDigest;
use App\Models\InventoryBatches;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\StockReceipts;
use App\Models\StorageLocations;
use App\Models\Suppliers;
use App\Models\User;
use App\Notifications\ExpiringStockDigest;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-28 07:00:00');

    $this->custodian = User::factory()->create();

    InventoryCategories::factory()->create();
    $this->receipt = StockReceipts::factory()->create([
        'supplier_id' => Suppliers::factory()->create()->id,
        'received_by' => $this->custodian->id,
    ]);
    $this->location = StorageLocations::factory()->create(['name' => 'Cold Room']);
    $this->item = InventoryItems::factory()->create(['name' => 'Alcohol 70%', 'item_code' => 'INV-0001', 'requires_expiry' => true]);
});

function digestBatch(?int $days, int $qty = 10): InventoryBatches
{
    return InventoryBatches::factory()->create([
        'inventory_item_id' => test()->item->id,
        'stock_receipt_id' => test()->receipt->id,
        'storage_location_id' => test()->location->id,
        'received_qty' => 10,
        'remaining_qty' => $qty,
        'received_at' => now()->subMonths(6),
        'expiration_date' => $days === null ? null : today()->addDays($days),
    ]);
}

function sentDigest(): ExpiringStockDigest
{
    return Notification::sent(test()->custodian, ExpiringStockDigest::class)->sole();
}

test('the digest groups batches by how soon they expire, soonest first', function () {
    $edge90 = digestBatch(90);
    $edge60 = digestBatch(60);
    $day31 = digestBatch(31);
    $edge30 = digestBatch(30);
    $today = digestBatch(0);
    digestBatch(-1);
    digestBatch(91);
    digestBatch(5, qty: 0);
    digestBatch(null);

    $this->artisan('inventory:send-expiry-digest')->assertSuccessful();

    $digest = sentDigest();

    expect($digest->counts)->toBe([30 => 2, 60 => 2, 90 => 1])
        ->and($digest->expiredCount)->toBe(1)
        ->and(array_column($digest->batches, 'batch_number'))->toBe([
            $today->batch_number, $edge30->batch_number, $day31->batch_number, $edge60->batch_number, $edge90->batch_number,
        ])
        ->and(array_column($digest->batches, 'days_left'))->toBe([0, 30, 31, 60, 90]);
});

test('only active users with stock alerts on get the digest', function () {
    $optedOut = User::factory()->create(['notify_stock_alerts' => false]);
    $inactive = User::factory()->create();
    $inactive->forceFill(['is_active' => false])->save();
    digestBatch(10);

    $this->artisan('inventory:send-expiry-digest')->assertSuccessful();

    Notification::assertSentTo($this->custodian, ExpiringStockDigest::class);
    Notification::assertNotSentTo([$optedOut, $inactive], ExpiringStockDigest::class);
});

test('nothing is sent when no batch is expired or expiring within 90 days', function () {
    digestBatch(91);
    digestBatch(-5, qty: 0);

    $this->artisan('inventory:send-expiry-digest')->assertSuccessful();

    Notification::assertNothingSent();
});

test('the email lists the batches and links to expiration monitoring', function () {
    $batch = digestBatch(1);
    digestBatch(-3);

    $this->artisan('inventory:send-expiry-digest')->assertSuccessful();

    $mail = sentDigest()->toMail($this->custodian);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Expiry reminder: 1 batch expiring within 90 days')
        ->and($html)->toContain('Alcohol 70%')
        ->toContain('INV-0001')
        ->toContain($batch->batch_number)
        ->toContain('Cold Room')
        ->toContain('Dec 29, 2026 (1 day)')
        ->toContain('already expired and still has stock on record')
        ->toContain(route('monitoring.expiration-monitoring', ['status' => '90']))
        ->toContain('<table')
        ->not->toContain('| :---');
});

test('with only expired stock the email asks for a write-off', function () {
    digestBatch(-3);
    digestBatch(-4);

    $this->artisan('inventory:send-expiry-digest')->assertSuccessful();

    $mail = sentDigest()->toMail($this->custodian);

    expect($mail->subject)->toBe('Expiry reminder: 2 expired batches to write off')
        ->and((string) $mail->render())->toContain(route('monitoring.expiration-monitoring', ['status' => 'expired']))
        ->not->toContain('Use these first');
});

test('a long list is cut off and the rest are counted', function () {
    foreach (range(1, SendExpiryDigest::MAX_LISTED + 2) as $ignored) {
        digestBatch(20);
    }

    $this->artisan('inventory:send-expiry-digest')->assertSuccessful();

    $digest = sentDigest();

    expect($digest->batches)->toHaveCount(SendExpiryDigest::MAX_LISTED)
        ->and((string) $digest->toMail($this->custodian)->render())->toContain('2 more batches expiring later are listed');
});

test('the digest is scheduled for Monday mornings', function () {
    $event = collect(app(Schedule::class)->events())
        ->sole(fn ($event) => str_contains((string) $event->command, 'inventory:send-expiry-digest'));

    expect($event->expression)->toBe('0 7 * * 1');
});

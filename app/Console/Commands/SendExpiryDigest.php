<?php

namespace App\Console\Commands;

use App\Models\InventoryBatches;
use App\Models\User;
use App\Notifications\ExpiringStockDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class SendExpiryDigest extends Command
{
    /** Batches listed in the email; the rest are counted and linked. */
    public const MAX_LISTED = 50;

    /**
     * @var string
     */
    protected $signature = 'inventory:send-expiry-digest';

    /**
     * @var string
     */
    protected $description = 'Email users with stock alerts on a list of batches expiring within 90 days and a count of expired batches still in stock';

    public function handle(): int
    {
        $within30 = InventoryBatches::query()->expiringWithin(30)->count();
        $within60 = InventoryBatches::query()->expiringWithin(60)->count();
        $within90 = InventoryBatches::query()->expiringWithin(90)->count();
        $expired = InventoryBatches::query()->expired()->count();

        if ($within90 + $expired === 0) {
            $this->info('No batches are expired or expiring within 90 days.');

            return self::SUCCESS;
        }

        $recipients = User::query()
            ->where('is_active', true)
            ->where('notify_stock_alerts', true)
            ->get();

        if ($recipients->isEmpty()) {
            $this->info('No active users have stock alerts on.');

            return self::SUCCESS;
        }

        $batches = InventoryBatches::query()
            ->expiringWithin(90)
            ->with(['inventoryItem:id,name,item_code,unit', 'storageLocation:id,name'])
            ->orderBy('expiration_date')
            ->orderBy('id')
            ->limit(self::MAX_LISTED)
            ->get();

        Notification::send($recipients, new ExpiringStockDigest(
            $batches,
            [30 => $within30, 60 => $within60 - $within30, 90 => $within90 - $within60],
            $expired,
        ));

        $this->info("Sent the expiry digest to {$recipients->count()} ".str('user')->plural($recipients->count()).'.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Notifications;

use App\Models\InventoryBatches;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * Weekly summary for users with stock alerts on: the batches that expire in the
 * next 90 days, soonest first, and how many already expired and need a write-off.
 */
class ExpiringStockDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Plain rows rather than models, so the queued job carries exactly what
     * was true when the digest was raised.
     *
     * @var array<int, array{item_code: string, name: string, batch_number: string, location: string, remaining_qty: int, unit: string|null, expires: string, days_left: int}>
     */
    public array $batches;

    /**
     * @param  Collection<int, InventoryBatches>  $batches  the soonest to expire, with `inventoryItem` and `storageLocation` loaded
     * @param  array{30: int, 60: int, 90: int}  $counts  batches expiring in 0-30, 31-60 and 61-90 days, including any not in $batches
     */
    public function __construct(Collection $batches, public array $counts, public int $expiredCount)
    {
        $this->batches = $batches->map(fn (InventoryBatches $batch): array => [
            'item_code' => (string) $batch->inventoryItem?->item_code,
            'name' => (string) $batch->inventoryItem?->name,
            'batch_number' => (string) $batch->batch_number,
            'location' => (string) $batch->storageLocation?->name,
            'remaining_qty' => (int) $batch->remaining_qty,
            'unit' => $batch->inventoryItem?->unit,
            'expires' => (string) $batch->expiration_date?->format('M d, Y'),
            'days_left' => (int) today()->diffInDays($batch->expiration_date, false),
        ])->values()->all();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expiring = $this->expiringCount();

        return (new MailMessage)
            ->subject($this->subject())
            ->markdown('mail.expiring-stock-digest', [
                'batches' => $this->batches,
                'counts' => $this->counts,
                'expiredCount' => $this->expiredCount,
                'expiringCount' => $expiring,
                'hiddenCount' => $expiring - count($this->batches),
                'monitoringUrl' => route('monitoring.expiration-monitoring', ['status' => $expiring > 0 ? '90' : 'expired']),
            ]);
    }

    public function subject(): string
    {
        $expiring = $this->expiringCount();

        if ($expiring === 0) {
            return "Expiry reminder: {$this->expiredCount} expired ".str('batch')->plural($this->expiredCount).' to write off';
        }

        return "Expiry reminder: {$expiring} ".str('batch')->plural($expiring).' expiring within 90 days';
    }

    private function expiringCount(): int
    {
        return array_sum($this->counts);
    }
}

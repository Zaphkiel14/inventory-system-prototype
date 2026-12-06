<?php

namespace Database\Factories;

use App\Enums\ReceiptStatus;
use App\Models\StockReceipts;
use App\Models\Suppliers;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<StockReceipts>
 */
class StockReceiptsFactory extends Factory
{
    protected $model = StockReceipts::class;

    public function definition(): array
    {
        // Relative to now() so tests that travelTo() a date never get a future receipt.
        $received = Carbon::instance(fake()->dateTimeBetween(now()->subMonths(6), now()->subDay()))
            ->setTime(fake()->numberBetween(8, 16), fake()->randomElement([0, 15, 30, 45]));

        return [
            'supplier_id' => Suppliers::factory(),
            // Purchases always carry a PO; the donation() state clears it.
            'purchase_order_number' => 'PO-'.$received->format('Y').'-'.fake()->unique()->numerify('#####'),
            'received_by' => User::factory(),
            'reference_number' => 'DR-'.fake()->unique()->numerify('######'),
            'received_date' => $received,
            // Deliveries arrive from half an hour to two days before they're logged as received.
            'delivery_date' => $received->copy()->subMinutes(fake()->numberBetween(30, 2 * 24 * 60)),
            'status' => fake()->boolean(80) ? ReceiptStatus::Complete : ReceiptStatus::Partial,
            'is_donation' => false,
            'remarks' => fake()->boolean(35) ? fake()->randomElement([
                'Delivered in good condition.',
                'Boxes slightly dented, contents intact.',
                'Remaining items to follow next week.',
                'Received after office hours.',
                'Checked against delivery receipt, no discrepancies.',
                'Supplier advised of short delivery.',
            ]) : null,
            'created_at' => $received,
            'updated_at' => $received,
        ];
    }

    public function complete(): static
    {
        return $this->state(['status' => ReceiptStatus::Complete]);
    }

    public function partial(): static
    {
        return $this->state([
            'status' => ReceiptStatus::Partial,
            'remarks' => 'Partial delivery, balance to follow.',
        ]);
    }

    public function donation(): static
    {
        return $this->state([
            'is_donation' => true,
            'purchase_order_number' => null,
            'remarks' => 'Donated stock, deed of donation on file.',
        ]);
    }

    public function receivedOn(CarbonInterface|string $date): static
    {
        $date = Carbon::parse($date);

        return $this->state([
            'received_date' => $date,
            'delivery_date' => $date->copy(),
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }
}

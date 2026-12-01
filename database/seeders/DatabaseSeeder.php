<?php

namespace Database\Seeders;

use App\Models\StickerSheetProfiles;
use App\Models\User;
use App\Services\Inventory\StockStatusMonitor;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Seeded admin password outside production when ADMIN_PASSWORD is blank. */
    private const DEV_ADMIN_PASSWORD = 'password';

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->admin()->create($this->adminAccount());

        // The migration inserts it; this keeps a default even if it was removed.
        StickerSheetProfiles::default();

        $monitor = app(StockStatusMonitor::class);

        // Seeded stock is history, not news: send no stock alerts for it.
        $monitor->muted(fn () => $this->call([
            StorageLocationsSeeder::class,
            SuppliersSeeder::class,
            InventoryCategoriesSeeder::class,
            InventoryItemsSeeder::class,
            StockReceiptsSeeder::class,
            InventoryBatchesSeeder::class,
            InventoryAdjustmentsSeeder::class,
            // After the stock seeders, so random deliveries never pick up
            // property items at costs outside their class.
            PropertyItemsSeeder::class,
            RequisitionsSeeder::class,
        ]));

        // Store each item's current status so the first real stock movement
        // is compared against the seeded state.
        $monitor->baseline();
    }

    /**
     * The seeded admin's details from config/admin.php (ADMIN_* env). In
     * production a missing email or password stops the seed, so a deploy can
     * never create an admin with a known password.
     *
     * @return array{name: string, email: string, password: string}
     */
    protected function adminAccount(): array
    {
        $name = config('admin.name');
        $email = config('admin.email');
        $password = config('admin.password');

        if (app()->isProduction() && (blank($email) || blank($password))) {
            throw new RuntimeException(
                'Set ADMIN_EMAIL and ADMIN_PASSWORD in the environment before seeding in production.'
            );
        }

        return [
            'name' => filled($name) ? (string) $name : 'Inventory System Admin',
            'email' => filled($email) ? (string) $email : 'inventory.system.admin@example.com',
            // Dev-only fallback; production always uses ADMIN_PASSWORD.
            'password' => Hash::make(filled($password) ? (string) $password : self::DEV_ADMIN_PASSWORD),
        ];
    }
}

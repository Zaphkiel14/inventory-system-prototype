<?php

namespace Database\Factories;

use App\Enums\RegistrationRequestStatus;
use App\Models\PropertyRegistrationRequests;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyRegistrationRequests>
 */
class PropertyRegistrationRequestsFactory extends Factory
{
    protected $model = PropertyRegistrationRequests::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source' => 'pmss',
            'external_ref' => 'PMSS-'.fake()->unique()->numerify('######'),
            'equipment_type_code' => fake()->randomElement(['LAPTOP', 'DESKTOP', 'PRINTER']),
            'description' => fake()->randomElement(['Laptop Computer 14"', 'Desktop Computer Set', 'Laser Printer']),
            'brand' => fake()->randomElement(['Dell', 'HP', 'Lenovo']),
            'model' => fake()->bothify('??-####'),
            'serial_number' => fake()->unique()->bothify('SN#########'),
            'property_number_claimed' => null,
            'location_text' => null,
            'custodian_name' => fake()->name(),
            'status' => RegistrationRequestStatus::Pending,
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => [
            'status' => RegistrationRequestStatus::Accepted,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => RegistrationRequestStatus::Rejected,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
            'reason' => 'Not hospital property.',
        ]);
    }

    public function createdByToken(int $tokenId): static
    {
        return $this->state(fn () => ['created_by_token_id' => $tokenId]);
    }
}

<?php

namespace Database\Factories;

use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Enums\VehicleType;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rider>
 */
class RiderFactory extends Factory
{
    protected $model = Rider::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => RiderStatus::PENDING,
            'is_available' => false,
            'vehicle_type' => fake()->randomElement(VehicleType::cases()),
            'id_document_path' => 'riders/id_docs/' . fake()->uuid() . '.jpg',
            'guarantor_name' => fake()->name(),
            'guarantor_phone' => '+23480' . fake()->numerify('########'),
            'approved_at' => null,
            'approved_by' => null,
        ];
    }

    /**
     * Indicate that the rider is approved.
     */
    public function approved(?User $admin = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RiderStatus::APPROVED,
            'approved_at' => now(),
            'approved_by' => $admin?->id ?? User::factory()->create(['role' => UserRole::ADMIN])->id,
            'is_available' => true,
        ]);
    }

    /**
     * Indicate that the rider is suspended.
     */
    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RiderStatus::SUSPENDED,
            'is_available' => false,
        ]);
    }
}

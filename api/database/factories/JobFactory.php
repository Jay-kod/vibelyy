<?php

namespace Database\Factories;

use App\Enums\JobStatus;
use App\Models\Depot;
use App\Models\Job;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Job>
 */
class JobFactory extends Factory
{
    protected $model = Job::class;

    public function definition(): array
    {
        return [
            'reference' => 'PKT-' . strtoupper(Str::random(5)),
            'customer_id' => User::factory(),
            'rider_id' => null,
            'depot_id' => Depot::factory(),
            'status' => JobStatus::AWAITING_PAYMENT,
            'waybill_number' => 'WB-' . fake()->numerify('######'),
            'goods_description' => fake()->sentence(),
            'size_tier_id' => SizeTier::factory(),
            'speed_tier_id' => SpeedTier::factory(),
            'collector_name' => fake()->name(),
            'collector_phone' => '+23480' . fake()->numerify('########'),
            'collector_note' => null,
            'dropoff_address' => fake()->streetAddress(),
            'dropoff_landmark' => fake()->streetName(),
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
            'receiver_name' => fake()->name(),
            'receiver_phone' => '+23480' . fake()->numerify('########'),
            'distance_km' => 3.50,
            'subtotal_kobo' => 100000,
            'total_kobo' => 100000,
            'commission_kobo' => 20000,
            'rider_earning_kobo' => 80000,
            'delivery_pin' => '1234',
            'pin_attempts' => 0,
        ];
    }
}

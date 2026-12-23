<?php

namespace Database\Factories;

use App\Models\SpeedTier;
use Illuminate\Database\Eloquent\Factories\Factory;

class SpeedTierFactory extends Factory
{
    protected $model = SpeedTier::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['standard', 'express']),
            'fee_kobo' => 0,
            'sla_minutes' => 120,
            'is_active' => true,
        ];
    }
}

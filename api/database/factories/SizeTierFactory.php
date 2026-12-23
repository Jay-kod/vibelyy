<?php

namespace Database\Factories;

use App\Models\SizeTier;
use Illuminate\Database\Eloquent\Factories\Factory;

class SizeTierFactory extends Factory
{
    protected $model = SizeTier::class;

    public function definition(): array
    {
        return [
            'name' => fake()->randomElement(['small', 'medium', 'large', 'bulky']),
            'fee_kobo' => 0,
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }
}

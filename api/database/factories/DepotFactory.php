<?php

namespace Database\Factories;

use App\Models\Depot;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepotFactory extends Factory
{
    protected $model = Depot::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company() . ' Motor Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => fake()->streetAddress(),
            'landmark' => fake()->streetName(),
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ];
    }
}

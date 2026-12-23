<?php

namespace Database\Seeders;

use App\Models\Depot;
use Illuminate\Database\Seeder;

class DepotSeeder extends Seeder
{
    public function run(): void
    {
        Depot::query()->updateOrCreate(
            ['name' => 'Keffi Main Motor Park', 'city' => 'Keffi'],
            [
                'state' => 'Nasarawa',
                'address_text' => 'Abuja-Keffi Expressway, Keffi',
                'landmark' => 'Total Filling Station / Overhead Bridge',
                'lat' => 8.8471000,
                'lng' => 7.8735000,
                'is_active' => true,
            ]
        );

        Depot::query()->updateOrCreate(
            ['name' => 'Angwan Lambu Park', 'city' => 'Keffi'],
            [
                'state' => 'Nasarawa',
                'address_text' => 'Opposite NSUK Main Gate, Keffi',
                'landmark' => 'NSUK Main Gate',
                'lat' => 8.8623000,
                'lng' => 7.8812000,
                'is_active' => true,
            ]
        );
    }
}

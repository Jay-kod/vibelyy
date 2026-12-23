<?php

namespace Database\Seeders;

use App\Models\DistanceBand;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use Illuminate\Database\Seeder;

class PricingSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Distance bands (fee in kobo: 100 kobo = 1 NGN)
        $bands = [
            ['min_km' => 0.00, 'max_km' => 3.00, 'fee_kobo' => 50000],   // ₦500
            ['min_km' => 3.01, 'max_km' => 7.00, 'fee_kobo' => 100000],  // ₦1,000
            ['min_km' => 7.01, 'max_km' => 15.00, 'fee_kobo' => 180000], // ₦1,800
            ['min_km' => 15.01, 'max_km' => 30.00, 'fee_kobo' => 350000], // ₦3,500
        ];

        foreach ($bands as $band) {
            DistanceBand::query()->updateOrCreate(
                ['min_km' => $band['min_km'], 'max_km' => $band['max_km']],
                ['fee_kobo' => $band['fee_kobo']]
            );
        }

        // 2. Speed tiers
        $speeds = [
            ['name' => 'standard', 'fee_kobo' => 0, 'sla_minutes' => 180, 'is_active' => true],
            ['name' => 'express', 'fee_kobo' => 50000, 'sla_minutes' => 60, 'is_active' => true],
        ];

        foreach ($speeds as $speed) {
            SpeedTier::query()->updateOrCreate(
                ['name' => $speed['name']],
                $speed
            );
        }

        // 3. Size tiers
        $sizes = [
            ['name' => 'small', 'fee_kobo' => 0, 'description' => 'Documents, small parcels, phones', 'is_active' => true],
            ['name' => 'medium', 'fee_kobo' => 30000, 'description' => 'Standard carton or bag', 'is_active' => true],
            ['name' => 'large', 'fee_kobo' => 70000, 'description' => 'Big sack or multiple cartons', 'is_active' => true],
            ['name' => 'bulky', 'fee_kobo' => 150000, 'description' => 'Heavy or oversized machinery/appliances', 'is_active' => true],
        ];

        foreach ($sizes as $size) {
            SizeTier::query()->updateOrCreate(
                ['name' => $size['name']],
                $size
            );
        }

        // 4. Default settings (all money stored as kobo strings)
        $settings = [
            'base_fee_kobo' => '50000', // ₦500 base
            'commission_percent' => '20', // 20% commission
            'free_waiting_minutes' => '15',
            'waiting_fee_per_10min_kobo' => '20000', // ₦200 per 10min
            'unpaid_job_expiry_minutes' => '30',
        ];

        foreach ($settings as $key => $val) {
            Setting::set($key, $val);
        }
    }
}

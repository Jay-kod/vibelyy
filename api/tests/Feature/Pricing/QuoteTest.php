<?php

namespace Tests\Feature\Pricing;

use App\Models\Depot;
use App\Models\DistanceBand;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Services\Pricing\DeliveryAreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('base_fee_kobo', '50000');
        Setting::set('commission_percent', '20');
        Setting::set('free_waiting_minutes', '15');
        Setting::set('waiting_fee_per_10min_kobo', '20000');
        Setting::set(DeliveryAreaService::SETTING_KEY, json_encode([
            [
                'name' => 'Keffi test area',
                'coordinates' => [[8.80, 7.80], [8.90, 7.80], [8.90, 7.95], [8.80, 7.95]],
            ],
        ], JSON_THROW_ON_ERROR));
        config(['services.google_maps.routes_api_key' => 'test-routes-key']);
        Http::fake([
            'routes.googleapis.com/*' => Http::response([
                'routes' => [['distanceMeters' => 2400]],
            ]),
        ]);

        DistanceBand::create(['min_km' => 0.00, 'max_km' => 5.00, 'fee_kobo' => 50000]);
        DistanceBand::create(['min_km' => 5.01, 'max_km' => 15.00, 'fee_kobo' => 120000]);
    }

    public function test_can_list_active_depots(): void
    {
        Depot::create([
            'name' => 'Active Depot',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Main Road',
            'landmark' => 'Roundabout',
            'is_active' => true,
        ]);

        Depot::create([
            'name' => 'Inactive Depot',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Old Road',
            'landmark' => 'Gate',
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/depots');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Active Depot');
    }

    public function test_can_list_speed_and_size_options(): void
    {
        SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);

        SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Parcel',
            'max_weight_kg' => 2.5,
            'is_active' => true,
        ]);
        SizeTier::create([
            'name' => 'bulky',
            'fee_kobo' => 150000,
            'description' => 'Heavy parcel',
            'max_weight_kg' => null,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/options');

        $response->assertOk()
            ->assertJsonStructure([
                'speed_tiers' => [
                    '*' => ['id', 'name', 'fee_kobo', 'sla_minutes', 'is_active'],
                ],
                'size_tiers' => [
                    '*' => ['id', 'name', 'fee_kobo', 'description', 'max_weight_kg', 'is_active'],
                ],
            ])
            ->assertJsonPath('size_tiers.0.max_weight_kg', 2.5)
            ->assertJsonPath('size_tiers.1.max_weight_kg', null);
    }

    public function test_quote_endpoint_validates_required_fields(): void
    {
        $response = $this->postJson('/api/v1/quotes', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'depot_id',
                'speed_tier_id',
                'size_tier_id',
                'dropoff_lat',
                'dropoff_lng',
            ]);
    }

    public function test_quote_rejects_dropoff_points_outside_configured_service_areas(): void
    {
        $request = $this->createQuoteRequestData(8.95, 8.00);

        $this->postJson('/api/v1/quotes', $request)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dropoff_location']);

        Http::assertNothingSent();
    }

    public function test_dropoff_point_on_service_area_boundary_is_supported(): void
    {
        $request = $this->createQuoteRequestData(8.80, 7.85);

        $this->postJson('/api/v1/quotes', $request)
            ->assertOk()
            ->assertJsonStructure(['quote_token', 'quote_expires_at']);
    }

    public function test_quote_fails_explicitly_when_service_areas_are_not_configured(): void
    {
        Setting::query()->where('key', DeliveryAreaService::SETTING_KEY)->delete();
        $request = $this->createQuoteRequestData();

        $this->postJson('/api/v1/quotes', $request)
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'service_areas_unavailable');
    }

    public function test_quote_endpoint_returns_itemized_price_lines(): void
    {
        $depot = Depot::create([
            'name' => 'Keffi Motor Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Expressway',
            'landmark' => 'Flyover',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);

        $speed = SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);

        $size = SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Document',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/quotes', [
            'depot_id' => $depot->id,
            'speed_tier_id' => $speed->id,
            'size_tier_id' => $size->id,
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'distance_km',
                'lines' => [
                    '*' => ['type', 'label', 'amount_kobo'],
                ],
                'subtotal_kobo',
                'total_kobo',
                'commission_kobo',
                'rider_earning_kobo',
                'waiting_fee_rule' => ['free_minutes', 'fee_per_10min_kobo'],
            ])
            ->assertJson([
                'subtotal_kobo' => 100000, // 50,000 base + 50,000 distance + 0 speed + 0 size
                'total_kobo' => 100000,
            ]);

        $this->assertNotEmpty($response->json('quote_token'));
        $this->assertNotEmpty($response->json('quote_expires_at'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://routes.googleapis.com/directions/v2:computeRoutes'
            && $request->hasHeader('X-Goog-Api-Key', 'test-routes-key')
            && $request['origin']['location']['latLng']['latitude'] === 8.8471
            && $request['destination']['location']['latLng']['longitude'] === 7.875);
    }

    public function test_quote_fails_explicitly_when_route_service_is_not_configured(): void
    {
        config(['services.google_maps.routes_api_key' => null]);

        Depot::create([
            'name' => 'Keffi Motor Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Expressway',
            'landmark' => 'Flyover',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);
        $speed = SpeedTier::create(['name' => 'standard', 'fee_kobo' => 0, 'sla_minutes' => 180, 'is_active' => true]);
        $size = SizeTier::create(['name' => 'small', 'fee_kobo' => 0, 'description' => 'Document', 'is_active' => true]);

        $this->postJson('/api/v1/quotes', [
            'depot_id' => 1,
            'speed_tier_id' => $speed->id,
            'size_tier_id' => $size->id,
            'dropoff_lat' => 8.85,
            'dropoff_lng' => 7.875,
        ])->assertStatus(503)
            ->assertJsonPath('code', 'route_unavailable');
    }

    private function createQuoteRequestData(float $latitude = 8.85, float $longitude = 7.875): array
    {
        $depot = Depot::create([
            'name' => 'Keffi Test Depot',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Main Road',
            'landmark' => 'Roundabout',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);
        $speedTier = SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);
        $sizeTier = SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Parcel',
            'is_active' => true,
        ]);

        return [
            'depot_id' => $depot->id,
            'speed_tier_id' => $speedTier->id,
            'size_tier_id' => $sizeTier->id,
            'dropoff_lat' => $latitude,
            'dropoff_lng' => $longitude,
        ];
    }
}

<?php

namespace Tests\Feature\Jobs;

use App\Enums\JobStatus;
use App\Events\JobStatusChanged;
use App\Models\Depot;
use App\Models\DistanceBand;
use App\Models\Job;
use App\Models\JobDraft;
use App\Models\KycSubmission;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use App\Services\Pricing\DeliveryAreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CreateJobTest extends TestCase
{
    use RefreshDatabase;

    protected Depot $depot;

    protected SpeedTier $speedTier;

    protected SizeTier $sizeTier;

    protected User $customer;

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
        DistanceBand::create(['min_km' => 5.01, 'max_km' => 15.00, 'fee_kobo' => 100000]);

        $this->depot = Depot::create([
            'name' => 'Keffi Main Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Expressway',
            'landmark' => 'Bridge',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);

        $this->speedTier = SpeedTier::create([
            'name' => 'standard',
            'fee_kobo' => 0,
            'sla_minutes' => 180,
            'is_active' => true,
        ]);

        $this->sizeTier = SizeTier::create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Small Parcel',
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'phone' => '+2348011112222',
            'profile_completed_at' => now(),
        ]);
    }

    public function test_unauthenticated_user_cannot_create_job(): void
    {
        $response = $this->postJson('/api/v1/jobs', []);

        $response->assertUnauthorized();
    }

    public function test_user_with_incomplete_profile_cannot_create_job(): void
    {
        $incompleteUser = User::factory()->create([
            'phone' => null,
            'profile_completed_at' => null,
        ]);
        $this->approveKyc($incompleteUser);

        $response = $this->actingAs($incompleteUser, 'sanctum')
            ->postJson('/api/v1/jobs', [
                'depot_id' => $this->depot->id,
            ]);

        $response->assertForbidden();
    }

    public function test_create_job_validates_required_fields(): void
    {
        $this->approveKyc($this->customer);
        $draft = JobDraft::query()->create([
            'user_id' => $this->customer->id,
            'data' => ['goods_description' => 'Incomplete parcel'],
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', ['draft_id' => $draft->id]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'depot_id',
                'waybill_number',
                'goods_description',
                'size_tier_id',
                'speed_tier_id',
                'collector_name',
                'collector_phone',
                'dropoff_landmark',
                'dropoff_lat',
                'dropoff_lng',
                'dropoff_pin_confirmed',
                'pickup_ready_confirmed',
                'receiver_name',
                'receiver_phone',
                'quote_token',
            ]);
        $this->assertDatabaseHas('job_drafts', ['id' => $draft->id]);
    }

    public function test_customer_cannot_create_job_without_approved_government_id(): void
    {
        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', [])
            ->assertForbidden()
            ->assertJsonPath('code', 'kyc_required')
            ->assertJsonPath('kyc_status', null);

        KycSubmission::query()->create([
            'user_id' => $this->customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => 'kyc/pending.pdf',
            'status' => 'pending',
        ]);

        $this->postJson('/api/v1/jobs', [])
            ->assertForbidden()
            ->assertJsonPath('code', 'kyc_required')
            ->assertJsonPath('kyc_status', 'pending');
    }

    public function test_customer_can_create_job_successfully(): void
    {
        Event::fake([JobStatusChanged::class]);
        $this->approveKyc($this->customer);

        $payload = [
            'depot_id' => $this->depot->id,
            'waybill_number' => 'WB-998822',
            'goods_description' => 'Carton of textbooks',
            'size_tier_id' => $this->sizeTier->id,
            'speed_tier_id' => $this->speedTier->id,
            'collector_name' => 'John Waybill Agent',
            'collector_phone' => '+2348033334444',
            'collector_note' => 'Show ID card at counter 4',
            'dropoff_landmark' => 'Opposite Total filling station',
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
            'dropoff_pin_confirmed' => true,
            'pickup_ready_confirmed' => true,
            'receiver_name' => 'Ahmed Sani',
            'receiver_phone' => '+2348055556666',
        ];
        $draft = JobDraft::query()->create([
            'user_id' => $this->customer->id,
            'data' => ['goods_description' => $payload['goods_description']],
        ]);
        $payload['draft_id'] = $draft->id;
        $payload['quote_token'] = $this->quoteTokenFor($payload);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', $payload);

        $response->assertCreated()
            ->assertJsonStructure([
                'message',
                'job' => [
                    'id',
                    'reference',
                    'status',
                    'customer_id',
                    'total_kobo',
                    'delivery_pin',
                    'price_lines' => [
                        '*' => ['type', 'label', 'amount_kobo'],
                    ],
                    'status_history' => [
                        '*' => ['to_status', 'created_at'],
                    ],
                ],
            ])
            ->assertJson([
                'job' => [
                    'status' => JobStatus::AWAITING_PAYMENT->value,
                    'dropoff_address' => 'Pinned location',
                    'customer_id' => $this->customer->id,
                    'total_kobo' => 100000, // 50,000 base + 50,000 distance
                ],
            ]);

        $jobId = $response->json('job.id');
        $reference = $response->json('job.reference');

        // Reference format PKT-XXXXX
        $this->assertStringStartsWith('PKT-', $reference);

        // Check database
        $this->assertDatabaseHas('jobs', [
            'id' => $jobId,
            'reference' => $reference,
            'customer_id' => $this->customer->id,
            'dropoff_address' => 'Pinned location',
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
            'status' => JobStatus::AWAITING_PAYMENT->value,
            'total_kobo' => 100000,
        ]);

        // Check price lines written
        $this->assertDatabaseHas('job_price_lines', [
            'job_id' => $jobId,
            'type' => 'base',
            'amount_kobo' => 50000,
        ]);

        // Check status history audit trail
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $jobId,
            'to_status' => JobStatus::AWAITING_PAYMENT->value,
            'actor_id' => $this->customer->id,
        ]);
        $this->assertNotNull(Job::findOrFail($jobId)->dropoff_pin_confirmed_at);
        $this->assertNotNull(Job::findOrFail($jobId)->pickup_ready_confirmed_at);
        $this->assertDatabaseMissing('job_drafts', ['id' => $draft->id]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_job_creation_rechecks_service_area_after_quote_is_issued(): void
    {
        $this->approveKyc($this->customer);
        $payload = [
            'depot_id' => $this->depot->id,
            'waybill_number' => 'WB-998823',
            'goods_description' => 'Carton of textbooks',
            'size_tier_id' => $this->sizeTier->id,
            'speed_tier_id' => $this->speedTier->id,
            'collector_name' => 'John Waybill Agent',
            'collector_phone' => '+2348033334444',
            'dropoff_address' => 'High Court Road, Keffi',
            'dropoff_landmark' => 'Opposite Total filling station',
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
            'dropoff_pin_confirmed' => true,
            'pickup_ready_confirmed' => true,
            'receiver_name' => 'Ahmed Sani',
            'receiver_phone' => '+2348055556666',
        ];
        $payload['quote_token'] = $this->quoteTokenFor($payload);
        Setting::set(DeliveryAreaService::SETTING_KEY, json_encode([
            [
                'name' => 'Different area',
                'coordinates' => [[9.00, 8.00], [9.10, 8.00], [9.10, 8.10], [9.00, 8.10]],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['dropoff_location']);

        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_customer_cannot_submit_a_quote_for_different_delivery_details(): void
    {
        $this->approveKyc($this->customer);
        $payload = [
            'depot_id' => $this->depot->id,
            'waybill_number' => 'WB-998822',
            'goods_description' => 'Carton of textbooks',
            'size_tier_id' => $this->sizeTier->id,
            'speed_tier_id' => $this->speedTier->id,
            'collector_name' => 'John Waybill Agent',
            'collector_phone' => '+2348033334444',
            'dropoff_address' => 'High Court Road, Keffi',
            'dropoff_landmark' => 'Opposite Total filling station',
            'dropoff_lat' => 8.8500,
            'dropoff_lng' => 7.8750,
            'dropoff_pin_confirmed' => true,
            'pickup_ready_confirmed' => true,
            'receiver_name' => 'Ahmed Sani',
            'receiver_phone' => '+2348055556666',
        ];
        $payload['quote_token'] = $this->quoteTokenFor($payload);
        $payload['dropoff_lat'] = 8.8510;
        $draft = JobDraft::query()->create([
            'user_id' => $this->customer->id,
            'data' => ['goods_description' => $payload['goods_description']],
        ]);
        $payload['draft_id'] = $draft->id;

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/jobs', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quote_token']);

        $this->assertDatabaseHas('job_drafts', ['id' => $draft->id]);
    }

    public function test_customer_can_view_own_job_but_not_others(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'depot_id' => $this->depot->id,
            'speed_tier_id' => $this->speedTier->id,
            'size_tier_id' => $this->sizeTier->id,
            'delivery_pin' => '4567',
        ]);

        // Customer views own job
        $response = $this->actingAs($this->customer, 'sanctum')
            ->getJson("/api/v1/jobs/{$job->id}");

        $response->assertOk()
            ->assertJsonPath('data.delivery_pin', '4567');

        // Another customer tries to view
        $otherCustomer = User::factory()->create(['profile_completed_at' => now()]);

        $unauthorizedResponse = $this->actingAs($otherCustomer, 'sanctum')
            ->getJson("/api/v1/jobs/{$job->id}");

        $unauthorizedResponse->assertForbidden();
    }

    private function approveKyc(User $customer): void
    {
        KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => 'kyc/approved.pdf',
            'status' => 'approved',
        ]);
    }

    private function quoteTokenFor(array $payload): string
    {
        $response = $this->postJson('/api/v1/quotes', [
            'depot_id' => $payload['depot_id'],
            'dropoff_lat' => $payload['dropoff_lat'],
            'dropoff_lng' => $payload['dropoff_lng'],
            'speed_tier_id' => $payload['speed_tier_id'],
            'size_tier_id' => $payload['size_tier_id'],
        ])->assertOk();

        return $response->json('quote_token');
    }
}

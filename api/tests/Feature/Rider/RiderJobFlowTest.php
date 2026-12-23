<?php

namespace Tests\Feature\Rider;

use App\Enums\JobStatus;
use App\Enums\PhotoType;
use App\Enums\UserRole;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\JobPhoto;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\CreatesPngFiles;
use Tests\TestCase;

class RiderJobFlowTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPngFiles;

    private User $riderUser;
    private Rider $rider;
    private User $otherRiderUser;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');

        $this->customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $this->riderUser = User::factory()->create(['role' => UserRole::RIDER]);
        $this->rider = Rider::factory()->approved()->create(['user_id' => $this->riderUser->id]);

        $this->otherRiderUser = User::factory()->create(['role' => UserRole::RIDER]);
        Rider::factory()->approved()->create(['user_id' => $this->otherRiderUser->id]);
    }

    public function test_rider_can_list_assigned_active_jobs(): void
    {
        $assignedJob = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        $unassignedJob = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => null,
            'status' => JobStatus::PAID,
        ]);

        $otherRiderJob = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->otherRiderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->getJson('/api/v1/rider/jobs?scope=active');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $assignedJob->id);
    }

    public function test_rider_cannot_update_unassigned_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->otherRiderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::AT_DEPOT->value,
            ]);

        $response->assertForbidden();
    }

    public function test_rider_can_transition_from_assigned_to_at_depot(): void
    {
        Event::fake([JobStatusChanged::class]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::AT_DEPOT->value,
                'note' => 'Arrived at Keffi Central Depot',
            ]);

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::AT_DEPOT->value);

        $this->assertDatabaseHas('jobs', [
            'id' => $job->id,
            'status' => JobStatus::AT_DEPOT->value,
        ]);

        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'from_status' => JobStatus::RIDER_ASSIGNED->value,
            'to_status' => JobStatus::AT_DEPOT->value,
            'actor_id' => $this->riderUser->id,
        ]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_rider_cannot_mark_picked_up_without_photo(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::AT_DEPOT,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::PICKED_UP->value,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['photos']);
    }

    public function test_rider_can_upload_photo_and_mark_picked_up(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::AT_DEPOT,
        ]);

        $file = UploadedFile::fake()->createWithContent('package_pickup.png', $this->pngImage(600, 600));

        // Upload photo
        $uploadResponse = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/photos", [
                'type' => PhotoType::GOODS_PICKUP->value,
                'photo' => $file,
            ]);

        $uploadResponse->assertCreated()
            ->assertJsonStructure([
                'photo' => ['id', 'job_id', 'type', 'url', 'created_at'],
                'message',
            ]);

        $this->assertDatabaseHas('job_photos', [
            'job_id' => $job->id,
            'type' => PhotoType::GOODS_PICKUP->value,
            'taken_by' => $this->riderUser->id,
        ]);

        // Now can transition to picked_up
        $statusResponse = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::PICKED_UP->value,
                'note' => 'Waybill verified and goods picked up',
            ]);

        $statusResponse->assertOk()
            ->assertJsonPath('job.status', JobStatus::PICKED_UP->value);
    }

    public function test_rider_can_advance_to_in_transit_and_arrived(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::PICKED_UP,
        ]);

        // Move to in_transit
        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::IN_TRANSIT->value,
            ])
            ->assertOk()
            ->assertJsonPath('job.status', JobStatus::IN_TRANSIT->value);

        // Move to arrived
        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::ARRIVED->value,
                'note' => 'Arrived at customer drop-off gate',
            ])
            ->assertOk()
            ->assertJsonPath('job.status', JobStatus::ARRIVED->value);
    }

    public function test_verify_pin_fails_with_incorrect_pin(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::ARRIVED,
            'delivery_pin' => '4821',
            'pin_attempts' => 0,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-pin", [
                'pin' => '0000',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);

        $this->assertEquals(1, $job->fresh()->pin_attempts);
    }

    public function test_verify_pin_locks_after_three_failed_attempts(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::ARRIVED,
            'delivery_pin' => '4821',
            'pin_attempts' => 2,
        ]);

        // 3rd failed attempt
        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-pin", [
                'pin' => '9999',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);

        $this->assertEquals(3, $job->fresh()->pin_attempts);

        // Subsequent attempt is permanently locked
        $responseLocked = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-pin", [
                'pin' => '4821',
            ]);

        $responseLocked->assertStatus(422)
            ->assertJsonValidationErrors(['pin']);
    }

    public function test_verify_pin_success_marks_job_delivered(): void
    {
        Event::fake([JobStatusChanged::class]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::ARRIVED,
            'delivery_pin' => '5432',
            'pin_attempts' => 0,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-pin", [
                'pin' => '5432',
            ]);

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::DELIVERED->value);

        $fresh = $job->fresh();
        $this->assertEquals(JobStatus::DELIVERED, $fresh->status);
        $this->assertNotNull($fresh->delivered_at);

        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'from_status' => JobStatus::ARRIVED->value,
            'to_status' => JobStatus::DELIVERED->value,
            'actor_id' => $this->riderUser->id,
        ]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_rider_can_fail_pickup_with_reason(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::AT_DEPOT,
        ]);

        $response = $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::FAILED_PICKUP->value,
                'note' => 'Waybill was not found at park clerk office',
            ]);

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::FAILED_PICKUP->value);

        $this->assertEquals(JobStatus::FAILED_PICKUP, $job->fresh()->status);
    }

    public function test_signed_photo_route_serves_photo(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
        ]);

        $fakeContent = 'fake-image-bytes';
        $path = "jobs/{$job->id}/photos/proof.jpg";
        Storage::disk('private')->put($path, $fakeContent);

        $photo = JobPhoto::create([
            'job_id' => $job->id,
            'type' => PhotoType::DELIVERY_PROOF,
            'path' => $path,
            'taken_by' => $this->riderUser->id,
            'created_at' => now(),
        ]);

        $signedUrl = $photo->getTemporaryUrl(15);

        // Fetch using signed URL
        $response = $this->get($signedUrl);
        $response->assertOk();

        // Invalid signature fails
        $tamperedUrl = $signedUrl . '&tampered=1';
        $this->get($tamperedUrl)->assertForbidden();
    }

    public function test_suspended_rider_cannot_mutate_assigned_job(): void
    {
        $this->rider->forceFill(['status' => \App\Enums\RiderStatus::SUSPENDED])->save();

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::ARRIVED,
            'delivery_pin' => '4321',
        ]);

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::AT_DEPOT->value,
            ])
            ->assertForbidden();

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/photos", [
                'type' => PhotoType::DELIVERY_PROOF->value,
                'photo' => UploadedFile::fake()->createWithContent('proof.png', $this->pngImage(300, 300)),
            ])
            ->assertForbidden();

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-pin", [
                'pin' => '4321',
            ])
            ->assertForbidden();
    }

    public function test_rider_profile_returns_earnings_and_job_stats(): void
    {
        Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::IN_TRANSIT,
            'rider_earning_kobo' => 150000,
        ]);

        $completedJob = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::COMPLETED,
            'rider_earning_kobo' => 200000,
        ]);

        Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'status' => JobStatus::DELIVERED,
            'rider_earning_kobo' => 120000,
        ]);

        \App\Models\RiderPayout::create([
            'rider_id' => $this->riderUser->id,
            'job_id' => $completedJob->id,
            'amount_kobo' => 200000,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->actingAs($this->riderUser, 'sanctum')
            ->getJson('/api/v1/rider/profile')
            ->assertOk()
            ->assertJsonPath('applied', true)
            ->assertJsonPath('stats.active_jobs_count', 1)
            ->assertJsonPath('stats.completed_jobs_count', 2)
            ->assertJsonPath('stats.total_earned_kobo', 320000)
            ->assertJsonPath('stats.paid_out_kobo', 200000)
            ->assertJsonPath('stats.pending_payout_kobo', 120000);
    }
}

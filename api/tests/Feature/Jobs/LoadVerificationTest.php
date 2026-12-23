<?php

namespace Tests\Feature\Jobs;

use App\Enums\JobStatus;
use App\Enums\PhotoType;
use App\Enums\PriceLineType;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\JobPhoto;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LoadVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $otherCustomer;

    private User $riderUser;

    private Rider $rider;

    private User $admin;

    private SizeTier $smallTier;

    private SizeTier $largeTier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');

        Setting::set('commission_percent', '20');

        $this->admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->otherCustomer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->riderUser = User::factory()->create(['role' => UserRole::RIDER]);
        $this->rider = Rider::factory()->approved()->create(['user_id' => $this->riderUser->id]);

        $this->smallTier = SizeTier::factory()->create([
            'name' => 'small',
            'fee_kobo' => 50000,
            'is_active' => true,
        ]);
        $this->largeTier = SizeTier::factory()->create([
            'name' => 'large',
            'fee_kobo' => 150000,
            'is_active' => true,
        ]);
    }

    public function test_matching_load_verification_marks_not_required_and_allows_pickup(): void
    {
        $job = $this->createAtDepotJobWithPhoto();

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-load", [
                'verified_size_tier_id' => $this->smallTier->id,
                'verified_weight_kg' => 3.5,
                'note' => 'Matches quoted parcel',
            ])
            ->assertOk()
            ->assertJsonPath('job.load_verification.approval_status', 'not_required')
            ->assertJsonPath('job.load_verification.adjustment_kobo', 0)
            ->assertJsonPath('job.load_verification.verified_weight_kg', 3.5);

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::PICKED_UP->value,
            ])
            ->assertOk()
            ->assertJsonPath('job.status', JobStatus::PICKED_UP->value);
    }

    public function test_changed_size_requires_customer_approval_and_blocks_pickup_until_approved(): void
    {
        $job = $this->createAtDepotJobWithPhoto(totalKobo: 200000);

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-load", [
                'verified_size_tier_id' => $this->largeTier->id,
                'verified_weight_kg' => 14.2,
                'note' => 'Heavy sack instead of small box',
            ])
            ->assertOk()
            ->assertJsonPath('job.load_verification.approval_status', 'pending')
            ->assertJsonPath('job.load_verification.adjustment_kobo', 100000)
            ->assertJsonPath('job.load_verification.proposed_total_kobo', 300000);

        $this->assertGreaterThan(0, $this->customer->notifications()->count());
        $this->assertGreaterThan(0, $this->admin->notifications()->count());

        // Pickup blocked while pending
        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::PICKED_UP->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['load_verification']);

        // Other customer cannot approve
        $this->actingAs($this->otherCustomer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/load-approval", [
                'decision' => 'approve',
            ])
            ->assertForbidden();

        // Owner approves
        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/load-approval", [
                'decision' => 'approve',
            ])
            ->assertOk()
            ->assertJsonPath('job.load_verification.approval_status', 'approved')
            ->assertJsonPath('job.total_kobo', 300000);

        $fresh = $job->fresh();
        $this->assertSame($this->largeTier->id, $fresh->size_tier_id);
        $this->assertSame(300000, $fresh->total_kobo);
        $this->assertSame(60000, $fresh->commission_kobo);
        $this->assertSame(240000, $fresh->rider_earning_kobo);
        $this->assertDatabaseHas('job_price_lines', [
            'job_id' => $job->id,
            'type' => PriceLineType::SIZE->value,
            'amount_kobo' => 100000,
        ]);
        $this->assertGreaterThan(0, $this->riderUser->notifications()->count());

        // Pickup now succeeds
        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/status", [
                'status' => JobStatus::PICKED_UP->value,
            ])
            ->assertOk()
            ->assertJsonPath('job.status', JobStatus::PICKED_UP->value);
    }

    public function test_customer_declining_revised_fee_cancels_job_and_blocks_pickup(): void
    {
        $job = $this->createAtDepotJobWithPhoto(totalKobo: 200000);

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-load", [
                'verified_size_tier_id' => $this->largeTier->id,
            ])
            ->assertOk();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/load-approval", [
                'decision' => 'reject',
                'reason' => 'Too expensive',
            ])
            ->assertOk()
            ->assertJsonPath('job.status', JobStatus::CANCELLED->value)
            ->assertJsonPath('job.load_verification.approval_status', 'rejected');

        $fresh = $job->fresh();
        $this->assertSame(JobStatus::CANCELLED, $fresh->status);
        $this->assertSame('Too expensive', $fresh->cancel_reason);
        $this->assertGreaterThan(0, $this->riderUser->notifications()->count());
    }

    public function test_suspended_or_unassigned_rider_cannot_verify_load(): void
    {
        $job = $this->createAtDepotJobWithPhoto();

        $otherRiderUser = User::factory()->create(['role' => UserRole::RIDER]);
        Rider::factory()->approved()->create(['user_id' => $otherRiderUser->id]);

        $this->actingAs($otherRiderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-load", [
                'verified_size_tier_id' => $this->largeTier->id,
            ])
            ->assertForbidden();

        $this->rider->forceFill(['status' => RiderStatus::SUSPENDED])->save();

        $this->actingAs($this->riderUser, 'sanctum')
            ->postJson("/api/v1/rider/jobs/{$job->id}/verify-load", [
                'verified_size_tier_id' => $this->largeTier->id,
            ])
            ->assertForbidden();
    }

    private function createAtDepotJobWithPhoto(int $totalKobo = 200000): Job
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $this->riderUser->id,
            'size_tier_id' => $this->smallTier->id,
            'status' => JobStatus::AT_DEPOT,
            'subtotal_kobo' => $totalKobo,
            'total_kobo' => $totalKobo,
            'commission_kobo' => (int) round($totalKobo * 0.2),
            'rider_earning_kobo' => $totalKobo - (int) round($totalKobo * 0.2),
        ]);

        JobPhoto::create([
            'job_id' => $job->id,
            'type' => PhotoType::GOODS_PICKUP,
            'path' => "jobs/{$job->id}/photos/pickup.png",
            'taken_by' => $this->riderUser->id,
            'created_at' => now(),
        ]);

        return $job;
    }
}

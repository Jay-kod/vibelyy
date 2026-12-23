<?php

namespace Tests\Feature\Jobs;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CancelJobTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $this->otherCustomer = User::factory()->create(['role' => UserRole::CUSTOMER]);
    }

    public function test_customer_can_cancel_unpaid_job(): void
    {
        Event::fake([JobStatusChanged::class]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel", [
                'reason' => 'Changed my mind about delivery',
            ]);

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::CANCELLED->value);

        $fresh = $job->fresh();
        $this->assertEquals(JobStatus::CANCELLED, $fresh->status);
        $this->assertNotNull($fresh->cancelled_at);

        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'from_status' => JobStatus::AWAITING_PAYMENT->value,
            'to_status' => JobStatus::CANCELLED->value,
            'actor_id' => $this->customer->id,
            'note' => 'Changed my mind about delivery',
        ]);

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_customer_can_cancel_paid_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PAID,
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel", [
                'reason' => 'Sender cancelled package shipment',
            ]);

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::CANCELLED->value);

        $this->assertEquals(JobStatus::CANCELLED, $job->fresh()->status);
    }

    public function test_customer_can_cancel_job_when_rider_assigned(): void
    {
        $riderUser = User::factory()->create(['role' => UserRole::RIDER]);
        Rider::factory()->approved()->create(['user_id' => $riderUser->id]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $riderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel");

        $response->assertOk()
            ->assertJsonPath('job.status', JobStatus::CANCELLED->value);
    }

    public function test_customer_can_cancel_job_at_depot_and_reason_is_persisted(): void
    {
        $riderUser = User::factory()->create(['role' => UserRole::RIDER]);
        Rider::factory()->approved()->create(['user_id' => $riderUser->id]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $riderUser->id,
            'status' => JobStatus::AT_DEPOT,
        ]);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel", [
                'reason' => 'Package delayed at park',
            ])
            ->assertOk()
            ->assertJsonPath('job.status', JobStatus::CANCELLED->value);

        $fresh = $job->fresh();
        $this->assertEquals(JobStatus::CANCELLED, $fresh->status);
        $this->assertSame('Package delayed at park', $fresh->cancel_reason);
    }

    public function test_customer_cannot_cancel_job_after_picked_up(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::PICKED_UP,
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel");

        $response->assertForbidden();
    }

    public function test_customer_cannot_cancel_in_transit_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::IN_TRANSIT,
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel");

        $response->assertForbidden();
    }

    public function test_other_customer_cannot_cancel_job(): void
    {
        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        $response = $this->actingAs($this->otherCustomer, 'sanctum')
            ->postJson("/api/v1/jobs/{$job->id}/cancel");

        $response->assertForbidden();
    }

    public function test_customer_can_view_job_with_timeline_and_rider_details(): void
    {
        $riderUser = User::factory()->create([
            'name' => 'Musa Danjuma',
            'phone' => '+2348011223344',
            'role' => UserRole::RIDER,
        ]);

        $job = Job::factory()->create([
            'customer_id' => $this->customer->id,
            'rider_id' => $riderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
            'delivery_pin' => '7890',
        ]);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->getJson("/api/v1/jobs/{$job->id}");

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'reference',
                    'status',
                    'delivery_pin',
                    'rider' => ['id', 'name', 'phone'],
                    'status_history',
                    'price_lines',
                ],
            ])
            ->assertJsonPath('data.delivery_pin', '7890')
            ->assertJsonPath('data.rider.name', 'Musa Danjuma');
    }
}

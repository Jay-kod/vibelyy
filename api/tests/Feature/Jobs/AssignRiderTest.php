<?php

namespace Tests\Feature\Jobs;

use App\Actions\Jobs\AssignRider;
use App\Actions\Jobs\ReassignRider;
use App\Enums\JobStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Events\JobRiderReassigned;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssignRiderTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_assign_approved_rider_to_paid_job(): void
    {
        Event::fake([JobStatusChanged::class]);

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $riderUser = User::factory()->create(['role' => UserRole::RIDER]);

        $rider = Rider::factory()->approved($admin)->create([
            'user_id' => $riderUser->id,
        ]);

        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::PAID,
            'rider_id' => null,
        ]);

        $action = app(AssignRider::class);
        $updatedJob = $action->execute($job, $rider, $admin, 'Manual dispatch');

        $this->assertEquals(JobStatus::RIDER_ASSIGNED, $updatedJob->status);
        $this->assertEquals($riderUser->id, $updatedJob->rider_id);

        $this->assertDatabaseHas('jobs', [
            'id' => $job->id,
            'status' => JobStatus::RIDER_ASSIGNED->value,
            'rider_id' => $riderUser->id,
        ]);

        // Status history recorded
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $job->id,
            'from_status' => JobStatus::PAID->value,
            'to_status' => JobStatus::RIDER_ASSIGNED->value,
            'actor_id' => $admin->id,
        ]);

        Event::assertDispatched(JobStatusChanged::class, function ($event) use ($job, $admin) {
            return $event->job->id === $job->id
                && $event->fromStatus === JobStatus::PAID
                && $event->toStatus === JobStatus::RIDER_ASSIGNED
                && $event->actor->id === $admin->id;
        });
    }

    public function test_admin_rider_reassignment_emits_reasoned_event_without_exposing_delivery_pin(): void
    {
        Event::fake([JobStatusChanged::class, JobRiderReassigned::class]);

        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Dispatch Admin']);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $previousRiderUser = User::factory()->create(['role' => UserRole::RIDER, 'name' => 'Previous Rider']);
        $newRiderUser = User::factory()->create(['role' => UserRole::RIDER, 'name' => 'New Rider']);
        Rider::factory()->approved($admin)->create(['user_id' => $previousRiderUser->id]);
        $newRider = Rider::factory()->approved($admin)->create(['user_id' => $newRiderUser->id]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $previousRiderUser->id,
            'status' => JobStatus::RIDER_ASSIGNED,
            'delivery_pin' => '9988',
        ]);

        app(ReassignRider::class)->execute(
            $job,
            $newRider,
            $admin,
            'Previous rider unavailable; PIN 9988 must stay private',
        );

        Event::assertDispatched(JobRiderReassigned::class, function (JobRiderReassigned $event) use (
            $job,
            $previousRiderUser,
            $newRiderUser,
            $admin,
        ): bool {
            return $event->jobId === $job->id
                && $event->previousRiderId === $previousRiderUser->id
                && $event->previousRiderName === 'Previous Rider'
                && $event->newRiderId === $newRiderUser->id
                && $event->actorName === $admin->name
                && $event->reason === 'Previous rider unavailable; PIN [redacted] must stay private';
        });
    }

    public function test_cannot_assign_rider_to_unpaid_job(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $riderUser = User::factory()->create(['role' => UserRole::RIDER]);
        $rider = Rider::factory()->approved($admin)->create(['user_id' => $riderUser->id]);

        $job = Job::factory()->create([
            'status' => JobStatus::AWAITING_PAYMENT,
            'rider_id' => null,
        ]);

        $this->expectException(ValidationException::class);

        $action = app(AssignRider::class);
        $action->execute($job, $rider, $admin, 'Manual dispatch');
    }

    public function test_cannot_assign_unapproved_rider(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $riderUser = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $rider = Rider::factory()->create([
            'user_id' => $riderUser->id,
            'status' => RiderStatus::PENDING,
        ]);

        $job = Job::factory()->create([
            'status' => JobStatus::PAID,
            'rider_id' => null,
        ]);

        $this->expectException(ValidationException::class);

        $action = app(AssignRider::class);
        $action->execute($job, $rider, $admin, 'Manual dispatch');
    }
}

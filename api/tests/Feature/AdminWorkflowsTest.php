<?php

namespace Tests\Feature;

use App\Actions\Customers\SuspendCustomer;
use App\Actions\Jobs\OpenDispute;
use App\Actions\Jobs\ResolveDispute;
use App\Actions\Payouts\MarkRiderPayoutPaid;
use App\Actions\Admin\SetAdminStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Job;
use App\Models\RiderPayout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_suspension_revokes_access_to_authenticated_api_routes(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $token = $customer->createToken('customer-test')->plainTextToken;

        app(SuspendCustomer::class)->execute($customer, $admin, 'Abuse report');

        $this->assertSame(UserStatus::SUSPENDED, $customer->fresh()->status);
        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJson(['message' => 'This account is suspended.']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'customer.suspended',
            'subject_id' => $customer->id,
        ]);
    }

    public function test_admin_cannot_suspend_the_last_active_admin(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $this->expectException(ValidationException::class);
        app(SetAdminStatus::class)->execute($admin, $admin, UserStatus::SUSPENDED);
    }

    public function test_completed_job_payout_uses_frozen_job_earnings_and_audits_reference(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);
        $job = Job::factory()->create([
            'status' => JobStatus::COMPLETED,
            'rider_id' => $rider->id,
            'rider_earning_kobo' => 81_500,
        ]);
        RiderPayout::query()->create([
            'rider_id' => $rider->id,
            'job_id' => $job->id,
            'amount_kobo' => 1,
            'status' => 'pending',
        ]);

        $payout = app(MarkRiderPayoutPaid::class)->execute($job, $admin, 'BANK-REF-204');

        $this->assertSame(81_500, $payout->amount_kobo);
        $this->assertSame('paid', $payout->status);
        $this->assertSame('BANK-REF-204', $payout->note);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payout.paid',
            'subject_id' => $payout->id,
        ]);
    }

    public function test_dispute_workflow_transitions_job_and_records_resolution(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $job = Job::factory()->create(['status' => JobStatus::PAID]);

        $dispute = app(OpenDispute::class)->execute($job, $admin, 'Package issue');

        $this->assertSame(JobStatus::DISPUTED, $job->fresh()->status);
        $this->assertSame('open', $dispute->status);

        $resolved = app(ResolveDispute::class)->execute($dispute, $admin, 'Evidence reviewed');

        $this->assertSame('resolved', $resolved->status);
        $this->assertSame('Evidence reviewed', $resolved->resolution_note);
        $this->assertSame(JobStatus::DISPUTED, $job->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'dispute.resolved',
            'subject_id' => $dispute->id,
        ]);
    }

    public function test_dispute_resolution_can_apply_completed_job_outcome(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $job = Job::factory()->create(['status' => JobStatus::PAID]);

        $dispute = app(OpenDispute::class)->execute($job, $admin, 'Delivery check');
        $resolved = app(ResolveDispute::class)->execute($dispute, $admin, 'Confirmed delivered', JobStatus::COMPLETED);

        $this->assertSame('resolved', $resolved->status);
        $this->assertSame(JobStatus::COMPLETED, $job->fresh()->status);
    }

    public function test_admin_can_mark_delivered_job_completed_via_action_endpoint(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $job = Job::factory()->create(['status' => JobStatus::DELIVERED]);

        $this->actingAs($admin)
            ->postJson("/admin/api/actions/job.complete/{$job->id}")
            ->assertOk()
            ->assertJsonPath('data.status', JobStatus::COMPLETED->value);

        $this->assertSame(JobStatus::COMPLETED, $job->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'job.completed',
            'subject_id' => $job->id,
        ]);
    }
}

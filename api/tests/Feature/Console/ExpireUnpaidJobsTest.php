<?php

namespace Tests\Feature\Console;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpireUnpaidJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_artisan_command_expires_jobs_older_than_threshold(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        // Old unpaid job (90 minutes ago)
        $expiredJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'created_at' => now()->subMinutes(90),
        ]);

        // Recent unpaid job (20 minutes ago)
        $recentJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'created_at' => now()->subMinutes(20),
        ]);

        // Paid job created 2 hours ago
        $paidJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::PAID,
            'created_at' => now()->subHours(2),
        ]);

        $this->artisan('jobs:expire-unpaid --minutes=60')
            ->expectsOutput('Successfully expired 1 unpaid delivery job(s).')
            ->assertSuccessful();

        // Expired job is cancelled
        $this->assertEquals(JobStatus::CANCELLED, $expiredJob->fresh()->status);
        $this->assertDatabaseHas('job_status_history', [
            'job_id' => $expiredJob->id,
            'from_status' => JobStatus::AWAITING_PAYMENT->value,
            'to_status' => JobStatus::CANCELLED->value,
        ]);

        // Recent job is still awaiting payment
        $this->assertEquals(JobStatus::AWAITING_PAYMENT, $recentJob->fresh()->status);

        // Paid job remains paid
        $this->assertEquals(JobStatus::PAID, $paidJob->fresh()->status);
    }

    public function test_artisan_command_uses_admin_setting_when_option_omitted(): void
    {
        User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        Setting::set('unpaid_job_expiry_minutes', '30');

        $expiredJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'created_at' => now()->subMinutes(45),
        ]);
        $freshJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
            'created_at' => now()->subMinutes(15),
        ]);

        $this->artisan('jobs:expire-unpaid')
            ->expectsOutput('Successfully expired 1 unpaid delivery job(s).')
            ->assertSuccessful();

        $this->assertEquals(JobStatus::CANCELLED, $expiredJob->fresh()->status);
        $this->assertEquals(JobStatus::AWAITING_PAYMENT, $freshJob->fresh()->status);
    }
}

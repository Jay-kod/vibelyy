<?php

namespace Tests\Feature\Console;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Dispute;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompleteDeliveredJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_completes_aged_delivered_jobs_without_open_disputes(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $ready = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::DELIVERED,
            'delivered_at' => now()->subHours(25),
        ]);

        $recent = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::DELIVERED,
            'delivered_at' => now()->subHours(2),
        ]);

        $disputed = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::DELIVERED,
            'delivered_at' => now()->subHours(30),
        ]);
        Dispute::create([
            'job_id' => $disputed->id,
            'opened_by' => $admin->id,
            'reason' => 'Open customer issue',
            'status' => 'open',
        ]);

        $this->artisan('jobs:complete-delivered --hours=24')
            ->expectsOutput('Successfully completed 1 delivered job(s).')
            ->assertSuccessful();

        $this->assertEquals(JobStatus::COMPLETED, $ready->fresh()->status);
        $this->assertEquals(JobStatus::DELIVERED, $recent->fresh()->status);
        $this->assertEquals(JobStatus::DELIVERED, $disputed->fresh()->status);
    }
}

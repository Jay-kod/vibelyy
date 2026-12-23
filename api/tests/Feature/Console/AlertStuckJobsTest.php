<?php

namespace Tests\Feature\Console;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertStuckJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_stuck_jobs_identifies_delayed_jobs(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);

        // Job stuck at depot > 2 hours
        $stuckDepotJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'status' => JobStatus::AT_DEPOT,
            'updated_at' => now()->subHours(3),
        ]);

        // Normal job at depot (< 2 hours)
        $normalDepotJob = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'status' => JobStatus::AT_DEPOT,
            'updated_at' => now()->subMinutes(30),
        ]);

        $this->artisan('jobs:alert-stuck')
            ->expectsOutputToContain('Total stuck jobs flagged: 1')
            ->assertSuccessful();

        $this->assertSame(1, $admin->notifications()->count());
    }

    public function test_alert_stuck_reports_all_normal_when_no_delays(): void
    {
        $this->artisan('jobs:alert-stuck')
            ->expectsOutput('No stuck jobs detected. All operations normal.')
            ->assertSuccessful();
    }
}

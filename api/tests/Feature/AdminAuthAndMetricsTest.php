<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Rider;
use App\Models\SpeedTier;
use App\Models\User;
use App\Services\Admin\DashboardMetrics;
use Carbon\CarbonInterface;
use Database\Seeders\TestAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class AdminAuthAndMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_admin_login_page_is_rendered(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('id="admin-app"', false)
            ->assertSee('data-section="login"', false)
            ->assertSee('<title>Pikit Operations</title>', false);
    }

    public function test_legacy_filament_panel_is_removed(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $this->get('/filament-legacy')->assertNotFound();
        $this->actingAs($admin)->get('/filament-legacy')->assertNotFound();
    }

    public function test_admin_can_sign_in_to_the_custom_dashboard(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'password' => 'correct-test-password',
        ]);

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'correct-test-password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_non_admin_cannot_sign_in_to_the_custom_dashboard(): void
    {
        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'password' => 'correct-test-password',
        ]);

        $this->post('/admin/login', [
            'email' => $customer->email,
            'password' => 'correct-test-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_local_test_admin_is_created_from_configured_credentials(): void
    {
        $this->app['env'] = 'local';
        config([
            'pikit.test_admin.email' => 'admin@pikit.test',
            'pikit.test_admin.password' => 'a-unique-local-test-password',
        ]);

        $this->seed(TestAdminSeeder::class);

        $admin = User::where('email', 'admin@pikit.test')->firstOrFail();

        $this->assertSame(UserRole::ADMIN, $admin->role);
        $this->assertTrue(Hash::check('a-unique-local-test-password', $admin->password));
    }

    public function test_local_test_admin_can_be_created_before_a_password_is_configured(): void
    {
        $this->app['env'] = 'local';
        config([
            'pikit.test_admin.email' => 'admin@pikit.test',
            'pikit.test_admin.password' => null,
        ]);

        $this->seed(TestAdminSeeder::class);

        $this->app['env'] = 'testing';

        $admin = User::where('email', 'admin@pikit.test')->firstOrFail();

        $this->assertSame(UserRole::ADMIN, $admin->role);
        $this->assertNull($admin->password);

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'not-configured-yet',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_test_admin_seeder_refuses_non_local_environments(): void
    {
        $this->expectException(RuntimeException::class);

        $this->seed(TestAdminSeeder::class);
    }

    public function test_overview_uses_collected_payment_statuses_and_current_periods(): void
    {
        $currentDate = now()->subDays(3);
        $currentJob = Job::factory()->create([
            'created_at' => $currentDate,
            'updated_at' => $currentDate,
        ]);
        $refundedJob = Job::factory()->create([
            'created_at' => $currentDate,
            'updated_at' => $currentDate,
        ]);
        $failedJob = Job::factory()->create([
            'created_at' => $currentDate,
            'updated_at' => $currentDate,
        ]);
        $previousDate = now()->subDays(40);
        $previousJob = Job::factory()->create([
            'created_at' => $previousDate,
            'updated_at' => $previousDate,
        ]);

        $this->createPayment($currentJob, 125_000, PaymentStatus::SUCCESS, $currentDate);
        $this->createPayment($refundedJob, 75_000, PaymentStatus::REFUNDED, $currentDate);
        $this->createPayment($failedJob, 200_000, PaymentStatus::FAILED, $currentDate);
        $this->createPayment($previousJob, 50_000, PaymentStatus::SUCCESS, $previousDate);

        Rider::factory()->create([
            'status' => RiderStatus::APPROVED,
            'is_available' => true,
        ]);
        Rider::factory()->create([
            'status' => RiderStatus::APPROVED,
            'is_available' => false,
        ]);
        Rider::factory()->create([
            'status' => RiderStatus::PENDING,
            'is_available' => true,
        ]);

        $metrics = app(DashboardMetrics::class)->overview();

        $this->assertSame(200_000, $metrics['collections']);
        $this->assertSame(50_000, $metrics['previous_collections']);
        $this->assertSame(3, $metrics['jobs']);
        $this->assertSame(1, $metrics['previous_jobs']);
        $this->assertSame(100_000, $metrics['average_payment']);
        $this->assertSame(50_000, $metrics['previous_average_payment']);
        $this->assertSame(1, $metrics['available_riders']);
    }

    public function test_today_operations_counts_revenue_commission_and_actionable_jobs(): void
    {
        $this->travelTo(now()->setTime(12, 0));

        $job = Job::factory()->create([
            'status' => JobStatus::PAID,
            'commission_kobo' => 24_000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createPayment($job, 120_000, PaymentStatus::SUCCESS, now());
        Job::factory()->create([
            'status' => JobStatus::AT_DEPOT,
            'updated_at' => now()->subHours(3),
        ]);
        Job::factory()->create([
            'status' => JobStatus::IN_TRANSIT,
            'updated_at' => now()->subHours(4),
        ]);

        $metrics = app(DashboardMetrics::class)->todayOperations();

        $this->assertSame(120_000, $metrics['revenue_today_kobo']);
        $this->assertSame(24_000, $metrics['commission_today_kobo']);
        $this->assertSame(1, $metrics['paid_unassigned']);
        $this->assertSame(2, $metrics['stuck_jobs']);
        $this->assertSame(1, $metrics['status_counts'][JobStatus::PAID->value]);
        $this->travelBack();
    }

    public function test_daily_collections_respect_period_boundaries(): void
    {
        $firstIncludedDay = now()->startOfDay()->subDays(6);
        $includedJob = Job::factory()->create();
        $excludedJob = Job::factory()->create();

        $this->createPayment(
            $includedJob,
            45_000,
            PaymentStatus::SUCCESS,
            $firstIncludedDay->copy()->addHours(8),
        );
        $this->createPayment(
            $excludedJob,
            95_000,
            PaymentStatus::SUCCESS,
            $firstIncludedDay->copy()->subSecond(),
        );

        $series = app(DashboardMetrics::class)->dailyCollections(7);

        $this->assertCount(7, $series['labels']);
        $this->assertSame(45_000, array_sum($series['values']));
    }

    public function test_refund_activity_includes_only_processed_refunds(): void
    {
        $job = Job::factory()->create();
        $payment = $this->createPayment($job, 100_000, PaymentStatus::SUCCESS, now());
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
        ]);

        Refund::query()->create([
            'payment_id' => $payment->id,
            'job_id' => $job->id,
            'amount_kobo' => 25_000,
            'reason' => 'Processed test refund',
            'status' => 'processed',
            'created_by' => $admin->id,
        ]);
        Refund::query()->create([
            'payment_id' => $payment->id,
            'job_id' => $job->id,
            'amount_kobo' => 15_000,
            'reason' => 'Pending test refund',
            'status' => 'pending',
            'created_by' => $admin->id,
        ]);

        $series = app(DashboardMetrics::class)->dailyProcessedRefunds(7);

        $this->assertSame(25_000, array_sum($series['values']));
    }

    public function test_collection_mix_groups_collected_amounts_by_speed_tier(): void
    {
        $standard = SpeedTier::factory()->create([
            'name' => 'standard',
        ]);
        $express = SpeedTier::factory()->create([
            'name' => 'express',
        ]);
        $standardJob = Job::factory()->create([
            'speed_tier_id' => $standard->id,
        ]);
        $expressJob = Job::factory()->create([
            'speed_tier_id' => $express->id,
        ]);

        $this->createPayment($standardJob, 40_000, PaymentStatus::SUCCESS, now());
        $this->createPayment($expressJob, 60_000, PaymentStatus::REFUNDED, now());

        $series = app(DashboardMetrics::class)->collectionsBySpeedTier(60);

        $this->assertSame(['express', 'standard'], $series['labels']);
        $this->assertSame([60_000, 40_000], $series['values']);
    }

    private function createPayment(
        Job $job,
        int $amountKobo,
        PaymentStatus $status,
        CarbonInterface $paidAt,
    ): Payment {
        $payment = Payment::query()->create([
            'job_id' => $job->id,
            'user_id' => $job->customer_id,
            'reference' => (string) Str::uuid(),
            'amount_kobo' => $amountKobo,
            'paid_at' => $paidAt,
        ]);
        $payment->status = $status;
        $payment->save();

        return $payment;
    }
}

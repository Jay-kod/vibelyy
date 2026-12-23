<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\PhotoType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AppInstallation;
use App\Models\AuditLog;
use App\Models\Depot;
use App\Models\DeviceToken;
use App\Models\Dispute;
use App\Models\Job;
use App\Models\JobPhoto;
use App\Models\JobStatusHistory;
use App\Models\KycSubmission;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundDetailsRequest;
use App\Models\Rider;
use App\Models\RiderPayout;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Models\User;
use App\Notifications\BrevoVerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdminCustomDashboardTest extends TestCase
{
    use RefreshDatabase;

    private bool $createdFrontendFixture = false;

    protected function setUp(): void
    {
        parent::setUp();

        $fixture = public_path('index.html');
        if (! is_file($fixture)) {
            file_put_contents($fixture, '<!doctype html><html><body>Pikit test fixture</body></html>');
            $this->createdFrontendFixture = true;
        }
    }

    protected function tearDown(): void
    {
        if ($this->createdFrontendFixture) {
            @unlink(public_path('index.html'));
        }

        parent::tearDown();
    }

    public function test_admin_can_sign_in_and_open_the_custom_dashboard(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
            'password' => 'correct-test-password',
        ]);

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'correct-test-password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('id="admin-app"', false)
            ->assertSee('data-section="dashboard"', false);
    }

    public function test_admin_login_ignores_a_stale_intended_logout_url(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
            'password' => 'correct-test-password',
        ]);

        $this->withSession(['url.intended' => '/admin/logout'])
            ->post('/admin/login', [
                'email' => $admin->email,
                'password' => 'correct-test-password',
            ])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('data-section="dashboard"', false);
    }

    public function test_admin_logout_invalidates_session_and_redirects_to_login(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($admin)
            ->post('/admin/logout')
            ->assertRedirect(route('admin.login'));

        $this->assertGuest();

        $this->get(route('admin.login'))->assertOk();
        $this->get('/admin/logout')->assertOk();
    }

    public function test_guest_is_redirected_to_admin_login_and_admin_api_returns_unauthorized(): void
    {
        $this->get('/admin')
            ->assertRedirect(route('admin.login'));

        $this->getJson('/admin/api/sections/dashboard')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_admin_loopback_ip_redirects_to_canonical_host_before_session_and_csrf(): void
    {
        $this->get('http://127.0.0.1:8001/admin/login')
            ->assertRedirect('http://localhost:8001/admin/login');

        $this->post('http://127.0.0.1:8001/admin/login', [
            'email' => 'admin@example.test',
            'password' => 'not-submitted',
        ])->assertRedirect('http://localhost:8001/admin/login');
    }

    public function test_non_admin_cannot_sign_in_or_access_admin_data(): void
    {
        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'password' => 'correct-test-password',
        ]);

        $this->post('/admin/login', [
            'email' => $customer->email,
            'password' => 'correct-test-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($customer)
            ->getJson('/admin/api/sections/dashboard')
            ->assertForbidden()
            ->assertJson(['message' => 'Administrator access is required.']);
    }

    public function test_suspended_admin_cannot_access_the_custom_dashboard(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::SUSPENDED,
        ]);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_admin_can_load_dashboard_and_filtered_job_data(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        foreach ([
            'd290f1ee-6c54-4b01-90e6-d701748f0851',
            '550e8400-e29b-41d4-a716-446655440000',
        ] as $installationId) {
            AppInstallation::query()->create([
                'installation_id' => $installationId,
                'platform' => 'android',
                'app_version' => '0.1.0',
                'last_seen_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/dashboard')
            ->assertOk()
            ->assertJsonPath('title', 'Dashboard')
            ->assertJsonPath('metrics.9.label', 'Reported installations (total)')
            ->assertJsonPath('metrics.9.value', 2)
            ->assertJsonStructure(['metrics', 'status_counts', 'attention_jobs']);

        $this->getJson('/admin/api/sections/jobs?status=paid&from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('title', 'Jobs')
            ->assertJsonStructure(['filters' => ['statuses', 'depots', 'riders', 'customers'], 'rows']);
    }

    public function test_admin_can_search_and_page_through_dashboard_activity(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
            'name' => 'Activity Admin',
        ]);
        $job = Job::factory()->create(['reference' => 'PKT-ACTIVITY-42']);
        JobStatusHistory::query()->create([
            'job_id' => $job->id,
            'from_status' => JobStatus::PAID,
            'to_status' => JobStatus::RIDER_ASSIGNED,
            'actor_id' => $admin->id,
            'created_at' => now()->subMinute(),
        ]);
        AuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => 'admin.pricing.updated',
            'subject_type' => Setting::class,
            'subject_id' => 1,
            'before_values' => ['secret' => 'must not be returned'],
            'after_values' => ['secret' => 'must not be returned'],
            'created_at' => now(),
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/dashboard/activity?per_page=1')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('data.0.type', 'admin_audit')
            ->assertJsonMissingPath('data.0.before_values');

        $this->getJson('/admin/api/dashboard/activity?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'job_status')
            ->assertJsonPath('data.0.description', 'PKT-ACTIVITY-42: Paid -> Rider assigned');

        $this->getJson('/admin/api/dashboard/activity?search=PKT-ACTIVITY-42')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.type', 'job_status');

        $this->getJson('/admin/api/dashboard/activity?search=admin.pricing.updated')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.type', 'admin_audit');
    }

    public function test_admin_can_view_paginated_rider_activity_without_sensitive_values(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
            'name' => 'Operations Admin',
        ]);
        $rider = Rider::factory()->approved($admin)->create();
        $rider->forceFill(['created_at' => now()->subMinutes(5)])->save();
        $job = Job::factory()->create([
            'rider_id' => $rider->user_id,
            'reference' => 'PKT-RIDER-ACTIVITY-42',
        ]);

        AuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => 'rider.suspended',
            'subject_type' => Rider::class,
            'subject_id' => $rider->id,
            'after_values' => [
                'reason' => 'Review required',
                'password' => 'must-not-be-returned',
                'delivery_pin' => '4321',
            ],
            'created_at' => now()->subMinutes(4),
        ]);
        AuditLog::query()->create([
            'actor_id' => $admin->id,
            'action' => 'job.rider_assigned',
            'subject_type' => Job::class,
            'subject_id' => $job->id,
            'after_values' => ['rider_id' => $rider->user_id, 'reason' => 'Initial assignment'],
            'created_at' => now()->subMinutes(3),
        ]);
        JobStatusHistory::query()->create([
            'job_id' => $job->id,
            'from_status' => JobStatus::PAID,
            'to_status' => JobStatus::RIDER_ASSIGNED,
            'actor_id' => $admin->id,
            'note' => 'Do not expose status note PIN 4321',
            'created_at' => now()->subMinutes(2),
        ]);
        JobPhoto::query()->create([
            'job_id' => $job->id,
            'type' => PhotoType::DELIVERY_PROOF,
            'path' => 'private/must-not-be-returned.jpg',
            'taken_by' => $rider->user_id,
            'created_at' => now()->subMinute(),
        ]);
        RiderPayout::query()->create([
            'rider_id' => $rider->user_id,
            'job_id' => $job->id,
            'amount_kobo' => 125000,
            'status' => 'paid',
            'paid_at' => now(),
            'paid_by' => $admin->id,
            'note' => 'PAYOUT-REF-42',
        ]);

        $this->actingAs($admin)
            ->getJson("/admin/api/riders/{$rider->id}/activity?per_page=2")
            ->assertOk()
            ->assertJsonPath('rider.id', $rider->id)
            ->assertJsonPath('total', 6)
            ->assertJsonPath('last_page', 3)
            ->assertJsonPath('data.0.type', 'payout')
            ->assertJsonPath('data.1.type', 'photo')
            ->assertDontSee('must-not-be-returned')
            ->assertDontSee('4321')
            ->assertDontSee('private/must-not-be-returned.jpg');

        $this->getJson("/admin/api/riders/{$rider->id}/activity?per_page=2&page=2")
            ->assertOk()
            ->assertJsonPath('data.0.type', 'job_status')
            ->assertJsonPath('data.0.reference', 'PKT-RIDER-ACTIVITY-42')
            ->assertJsonPath('data.1.type', 'assignment');

        $this->getJson("/admin/api/riders/{$rider->id}/activity?per_page=2&page=3")
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Rider suspended')
            ->assertJsonPath('data.0.description', 'Review required')
            ->assertJsonPath('data.1.title', 'Rider profile submitted');
    }

    public function test_admin_can_send_a_rider_a_password_reset_email_and_audit_the_request(): void
    {
        Notification::fake();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $riderUser = User::factory()->create([
            'role' => UserRole::RIDER,
            'password' => 'Old-Password9!',
            'email_verified_at' => now(),
        ]);
        $rider = Rider::factory()->create(['user_id' => $riderUser->id]);

        $this->actingAs($admin)
            ->postJson("/admin/api/riders/{$rider->id}/password-reset")
            ->assertOk()
            ->assertJsonPath('message', 'Password reset email sent to the rider.');

        Notification::assertSentTo($riderUser, ResetPassword::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'rider.password_reset_requested',
            'subject_type' => Rider::class,
            'subject_id' => $rider->id,
        ]);
        $this->assertArrayNotHasKey(
            'password',
            AuditLog::query()->where('action', 'rider.password_reset_requested')->firstOrFail()->after_values,
        );
    }

    public function test_admin_delivery_maps_use_named_depot_and_dropoff_points(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $depot = Depot::query()->create([
            'name' => 'Keffi Main Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Abuja-Keffi Expressway',
            'landmark' => 'Overhead Bridge',
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);
        $job = Job::factory()->create([
            'depot_id' => $depot->id,
            'dropoff_address' => 'House 12, High Court Road',
            'dropoff_landmark' => 'Opposite Central Mosque',
            'dropoff_lat' => 8.8502,
            'dropoff_lng' => 7.8751,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/depots')
            ->assertOk()
            ->assertJsonPath('rows.0.name', 'Keffi Main Park')
            ->assertJsonPath('rows.0.lat', '8.8471000')
            ->assertJsonPath('rows.0.lng', '7.8735000');

        $this->getJson('/admin/api/jobs/'.$job->id)
            ->assertOk()
            ->assertJsonPath('job.dropoff_location.name', 'House 12, High Court Road')
            ->assertJsonPath('job.dropoff_location.subtitle', 'Opposite Central Mosque · Job '.$job->reference)
            ->assertJsonPath('job.dropoff_location.lat', 8.8502)
            ->assertJsonPath('job.dropoff_location.lng', 7.8751);
    }

    public function test_admin_depot_coordinate_updates_are_saved_audited_and_returned_for_the_map(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $depot = Depot::query()->create([
            'name' => 'Keffi Main Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'address_text' => 'Abuja-Keffi Expressway',
            'landmark' => null,
            'lat' => 8.8471,
            'lng' => 7.8735,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/actions/depot.update/'.$depot->id, [
                'name' => $depot->name,
                'city' => $depot->city,
                'state' => $depot->state,
                'address_text' => $depot->address_text,
                'landmark' => $depot->landmark,
                'lat' => 8.85,
                'lng' => 7.88,
                'is_active' => $depot->is_active,
            ])
            ->assertOk();

        $this->assertSame('8.8500000', $depot->fresh()->lat);
        $this->assertSame('7.8800000', $depot->fresh()->lng);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'depot.updated',
            'subject_id' => $depot->id,
        ]);

        $this->getJson('/admin/api/sections/depots')
            ->assertOk()
            ->assertJsonPath('rows.0.lat', '8.8500000')
            ->assertJsonPath('rows.0.lng', '7.8800000');

        $this->getJson('/api/v1/depots')
            ->assertOk()
            ->assertJsonPath('data.0.lat', 8.85)
            ->assertJsonPath('data.0.lng', 7.88);
    }

    public function test_admin_can_create_a_depot_without_map_coordinates(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $response = $this->actingAs($admin)
            ->postJson('/admin/api/actions/depot.create', [
                'name' => 'Keffi Main Park',
                'city' => 'Keffi',
                'state' => 'Nasarawa',
                'address_text' => 'Abuja-Keffi Expressway',
                'landmark' => null,
                'lat' => null,
                'lng' => null,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Action completed.');

        $depotId = $response->json('data.id');

        $this->assertDatabaseHas('depots', [
            'id' => $depotId,
            'name' => 'Keffi Main Park',
            'city' => 'Keffi',
            'state' => 'Nasarawa',
            'landmark' => null,
            'lat' => null,
            'lng' => null,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'depot.created',
            'subject_id' => $depotId,
        ]);
    }

    public function test_admin_can_manage_size_tier_weight_limits_and_invalid_limits_are_rejected(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $tier = SizeTier::query()->create([
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Parcel',
            'max_weight_kg' => null,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/actions/pricing.size.update/'.$tier->id, [
                'name' => 'small',
                'fee_kobo' => 0,
                'description' => 'Parcel',
                'max_weight_kg' => 2.5,
                'is_active' => true,
            ])
            ->assertOk();

        $this->assertSame('2.50', $tier->fresh()->max_weight_kg);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pricing.size_tier_updated']);

        $this->postJson('/admin/api/actions/pricing.size.update/'.$tier->id, [
            'name' => 'small',
            'fee_kobo' => 0,
            'description' => 'Parcel',
            'max_weight_kg' => 0,
            'is_active' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['max_weight_kg']);

        $this->assertSame('2.50', $tier->fresh()->max_weight_kg);
    }

    public function test_admin_can_create_a_pending_rider_account_and_send_email_verification(): void
    {
        Notification::fake();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $password = 'Valid-Password9!';

        $response = $this->actingAs($admin)
            ->withSession([
                'admin.totp.step_up' => [
                    'admin_id' => $admin->id,
                    'purpose' => 'admin-action:rider.create',
                    'expires_at' => now()->addMinutes(2)->timestamp,
                ],
            ])
            ->postJson('/admin/api/riders', [
                'name' => 'New Test Rider',
                'email' => 'new-rider@example.test',
                'phone' => '+2348000000042',
                'password' => $password,
                'password_confirmation' => $password,
                'vehicle_type' => 'bike',
                'guarantor_name' => 'Test Guarantor',
                'guarantor_phone' => '+2348000000043',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.available', false)
            ->assertJsonMissingPath('data.password');

        $user = User::query()->where('email', 'new-rider@example.test')->firstOrFail();
        $rider = Rider::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame($password, $user->password);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertSame('pending', $rider->status->value);
        $this->assertFalse($rider->is_available);
        $this->assertSame($rider->id, $response->json('data.id'));

        Notification::assertSentTo($user, BrevoVerifyEmail::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'rider.created',
            'subject_id' => $rider->id,
        ]);
        $this->assertArrayNotHasKey(
            'password',
            AuditLog::query()->where('action', 'rider.created')->firstOrFail()->after_values,
        );
    }

    public function test_rider_account_creation_requires_totp_and_a_strong_confirmed_password(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $data = [
            'name' => 'New Test Rider',
            'email' => 'new-rider@example.test',
            'phone' => '+2348000000042',
            'password' => 'Valid-Password9!',
            'password_confirmation' => 'Valid-Password9!',
            'vehicle_type' => 'bike',
            'guarantor_name' => 'Test Guarantor',
            'guarantor_phone' => '+2348000000043',
        ];

        $this->actingAs($admin)
            ->postJson('/admin/api/riders', $data)
            ->assertForbidden();

        $this->withSession([
            'admin.totp.step_up' => [
                'admin_id' => $admin->id,
                'purpose' => 'admin-action:rider.create',
                'expires_at' => now()->addMinutes(2)->timestamp,
            ],
        ])
            ->postJson('/admin/api/riders', [
                ...$data,
                'password' => 'weak',
                'password_confirmation' => 'weak',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'new-rider@example.test']);
        $this->assertDatabaseCount('riders', 0);
    }

    public function test_dispatch_queue_prioritizes_short_sla_oldest_paid_jobs_and_balances_rider_workload(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $express = SpeedTier::factory()->create(['name' => 'express', 'sla_minutes' => 60]);
        $standard = SpeedTier::factory()->create(['name' => 'standard', 'sla_minutes' => 180]);

        $now = now();
        $olderExpress = $this->createPaidJob($express, $now->copy()->subMinutes(45));
        $newerExpress = $this->createPaidJob($express, $now->copy()->subMinutes(10));
        $olderStandard = $this->createPaidJob($standard, $now->copy()->subHours(4));
        $newerStandard = $this->createPaidJob($standard, $now->copy()->subHours(2)->subMinutes(30));

        $busyRider = Rider::factory()->approved($admin)->create();
        $availableRider = Rider::factory()->approved($admin)->create();
        Job::factory()->create([
            'rider_id' => $busyRider->user_id,
            'status' => JobStatus::IN_TRANSIT,
        ]);

        $response = $this->actingAs($admin)->getJson('/admin/api/sections/assign-queue')
            ->assertOk()
            ->assertJsonPath('rows.0.id', $olderExpress->id)
            ->assertJsonPath('rows.1.id', $newerExpress->id)
            ->assertJsonPath('rows.2.id', $olderStandard->id)
            ->assertJsonPath('rows.3.id', $newerStandard->id)
            ->assertJsonPath('rows.0.sla_minutes', 60)
            ->assertJsonPath('riders.0.id', $availableRider->id)
            ->assertJsonPath('riders.0.active_jobs_count', 0)
            ->assertJsonPath('riders.1.id', $busyRider->id)
            ->assertJsonPath('riders.1.active_jobs_count', 1);

        $this->assertSame(
            $now->copy()->addMinutes(15)->toIso8601String(),
            $response->json('rows.0.dispatch_deadline_at'),
        );
    }

    public function test_admin_can_save_and_load_named_service_area_polygons(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $areas = [
            [
                'name' => 'Central Keffi',
                'coordinates' => [[8.80, 7.80], [8.90, 7.80], [8.90, 7.95], [8.80, 7.95]],
            ],
        ];

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/service-areas')
            ->assertOk()
            ->assertJsonPath('areas', []);

        $this->postJson('/admin/api/actions/service-areas.update', ['areas' => $areas])
            ->assertOk()
            ->assertJsonPath('data.area_count', 1);

        $this->assertSame(
            $areas,
            json_decode((string) Setting::get('service_areas'), true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertDatabaseHas('audit_logs', ['action' => 'service_areas.updated']);

        $this->getJson('/admin/api/sections/service-areas')
            ->assertOk()
            ->assertJsonPath('areas.0.name', 'Central Keffi');
    }

    public function test_admin_cannot_save_service_area_with_fewer_than_three_distinct_points(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/actions/service-areas.update', [
                'areas' => [
                    [
                        'name' => 'Invalid area',
                        'coordinates' => [[8.80, 7.80], [8.80, 7.80], [8.80, 7.80]],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['areas.0.coordinates']);
    }

    public function test_admin_cannot_save_a_self_intersecting_service_area_polygon(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/actions/service-areas.update', [
                'areas' => [
                    [
                        'name' => 'Crossing area',
                        'coordinates' => [
                            [8.80, 7.80],
                            [8.90, 7.90],
                            [8.80, 7.90],
                            [8.90, 7.80],
                            [8.95, 7.95],
                        ],
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['areas.0.coordinates']);
    }

    public function test_customer_dashboard_reports_live_account_verification_and_action_status(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'email_verified_at' => now(),
            'phone' => '+2348012345678',
            'phone_verified_at' => now(),
            'profile_completed_at' => now(),
            'avatar_path' => 'profile-photos/customer/avatar.webp',
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/customers')
            ->assertOk()
            ->assertJsonPath('rows.0.id', $customer->id)
            ->assertJsonPath('rows.0.email_verified', true)
            ->assertJsonPath('rows.0.phone_verified', true)
            ->assertJsonPath('rows.0.needs_action', false)
            ->assertJsonPath('rows.0.created_at', $customer->created_at->toIso8601String());

        $detailResponse = $this->getJson('/admin/api/customers/'.$customer->id)
            ->assertOk()
            ->assertJsonPath('customer.created_at', $customer->created_at->toIso8601String())
            ->assertJsonPath('customer.needs_action', false);

        $avatarUrl = $detailResponse->json('customer.avatar_url');
        $this->assertNotEmpty($avatarUrl);
        $this->assertStringContainsString('/api/v1/profile-photos/'.$customer->id, $avatarUrl);

        parse_str((string) parse_url($avatarUrl, PHP_URL_QUERY), $avatarQuery);
        $this->assertArrayHasKey('signature', $avatarQuery);
        $this->assertGreaterThan(now()->timestamp, (int) $avatarQuery['expires']);
        $this->assertTrue(URL::hasValidSignature(Request::create($avatarUrl)));
    }

    public function test_customer_audit_masks_identity_and_device_secrets_and_surfaces_pending_review(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        KycSubmission::create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash('sha256', '12345678901'),
            'document_path' => 'kyc/private-document.pdf',
            'status' => 'pending',
            'consented_at' => now(),
            'consent_version' => KycSubmission::CONSENT_VERSION,
        ]);
        DeviceToken::create([
            'user_id' => $customer->id,
            'token' => 'private_fcm_device_token_value',
            'platform' => 'android',
        ]);
        $job = Job::factory()->create(['customer_id' => $customer->id]);
        Dispute::create([
            'job_id' => $job->id,
            'opened_by' => $customer->id,
            'reason' => 'Delivery issue',
            'status' => 'open',
        ]);
        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $customer->id,
            'reference' => 'audit-refund-payment-'.$job->id,
            'amount_kobo' => $job->total_kobo,
            'status' => PaymentStatus::SUCCESS,
        ]);
        $refund = Refund::create([
            'job_id' => $job->id,
            'payment_id' => $payment->id,
            'amount_kobo' => $job->total_kobo,
            'reason' => 'Bank transfer refund',
            'status' => 'processed',
            'created_by' => $admin->id,
        ]);
        RefundDetailsRequest::create([
            'refund_id' => $refund->id,
            'user_id' => $customer->id,
            'requested_by' => $admin->id,
            'status' => 'submitted',
            'request_note' => 'Bank transfer required.',
            'bank_name' => 'Example Private Bank',
            'account_name' => 'Customer Name',
            'account_number' => '0123456789',
            'requested_at' => now()->subHour(),
            'submitted_at' => now(),
        ]);

        $dashboard = $this->actingAs($admin)
            ->getJson('/admin/api/sections/dashboard')
            ->assertOk()
            ->assertJsonPath('customer_attention.0.type', 'identity')
            ->assertJsonPath('customer_attention.0.customer_id', $customer->id)
            ->assertJsonPath('customer_attention.0.detail', 'NIN ending 8901');
        $attentionItems = collect($dashboard->json('customer_attention'));
        $this->assertTrue($attentionItems->contains(
            fn (array $item): bool => $item['type'] === 'dispute',
        ));
        $this->assertTrue($attentionItems->contains(
            fn (array $item): bool => $item['type'] === 'refund-details'
                && $item['title'] === 'Refund details submitted for secure review',
        ));

        $this->getJson('/admin/api/customers/'.$customer->id)
            ->assertOk()
            ->assertJsonPath('customer.kyc_status', 'pending')
            ->assertJsonPath('customer.needs_action', true)
            ->assertJsonPath('kyc_submissions.0.id_last_four', '8901')
            ->assertJsonPath('push_devices.0.platform', 'android')
            ->assertDontSee('12345678901')
            ->assertDontSee('Example Private Bank')
            ->assertDontSee('0123456789')
            ->assertDontSee('private_fcm_device_token_value');
    }

    private function createPaidJob(SpeedTier $speedTier, Carbon $paidAt): Job
    {
        $job = Job::factory()->create([
            'status' => JobStatus::PAID,
            'speed_tier_id' => $speedTier->id,
        ]);

        $payment = new Payment([
            'job_id' => $job->id,
            'user_id' => $job->customer_id,
            'reference' => 'test-'.$job->id,
            'amount_kobo' => $job->total_kobo,
        ]);
        $payment->status = PaymentStatus::SUCCESS;
        $payment->paid_at = $paidAt;
        $payment->save();

        return $job;
    }
}

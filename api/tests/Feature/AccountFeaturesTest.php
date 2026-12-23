<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\SendCustomerPushNotification;
use App\Models\AuditLog;
use App\Models\DeviceToken;
use App\Models\Job;
use App\Models\KycSubmission;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\RefundDetailsRequest;
use App\Models\SavedPlace;
use App\Models\User;
use App\Notifications\CustomerAppNotification;
use App\Services\Admin\AuditLogger;
use App\Services\FirebaseConfiguration;
use App\Services\Security\AdminWebAuthnService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AccountFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_phone_verification_is_disabled_in_production_by_default(): void
    {
        $customer = User::factory()->create(['phone' => '+2348012345678']);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/phone-verification/demo-code')
            ->assertOk()
            ->assertJsonPath('demo_only', true)
            ->assertJsonPath('demo_code', '123456');

        $this->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertOk()
            ->assertJsonPath('demo_only', true);

        $this->assertNotNull($customer->fresh()->phone_verified_at);

        $this->app->detectEnvironment(fn () => 'production');
        $this->postJson('/api/v1/me/phone-verification/demo-code')->assertNotFound();
        $this->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])->assertNotFound();
    }

    public function test_local_phone_simulation_marks_phone_verified_and_moves_duplicate_phone(): void
    {
        $other = User::factory()->create(['phone' => '+2348162661713']);
        $customer = User::factory()->create(['phone' => null]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/phone-verification/simulate', [
                'phone' => '+2348162661713',
            ])
            ->assertOk()
            ->assertJsonPath('demo_only', true)
            ->assertJsonPath('user.phone', '+2348162661713')
            ->assertJsonPath('user.is_phone_verified', true)
            ->assertJsonPath('user.is_profile_complete', true);

        $this->assertNull($other->fresh()->phone);
        $this->assertNotNull($customer->fresh()->phone_verified_at);
        $this->assertNotNull($customer->fresh()->profile_completed_at);
    }

    public function test_local_phone_simulation_is_not_available_outside_local_or_testing(): void
    {
        $customer = User::factory()->create();
        $this->app->detectEnvironment(fn () => 'production');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/phone-verification/simulate', [
                'phone' => '+2348162661713',
            ])
            ->assertNotFound();
    }

    public function test_prototype_phone_simulation_is_allowlisted_and_does_not_reassign_an_existing_number(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'pikit.verification_simulation.enabled' => true,
            'pikit.verification_simulation.emails' => ['prototype@example.com'],
        ]);

        $customer = User::factory()->create([
            'email' => 'prototype@example.com',
            'phone' => '+2348012345678',
            'phone_verified_at' => null,
        ]);
        $otherCustomer = User::factory()->create(['phone' => '+2348162661713']);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/phone-verification/demo-code')
            ->assertOk()
            ->assertJsonPath('demo_code', '123456')
            ->assertJsonPath('demo_only', true);

        $this->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertOk()
            ->assertJsonPath('user.is_phone_verified', true);

        $this->postJson('/api/v1/me/phone-verification/simulate', [
            'phone' => '+2348162661713',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        $this->assertSame('+2348162661713', $otherCustomer->fresh()->phone);

        $this->postJson('/api/v1/me/phone-verification/simulate', [
            'phone' => '+2348098765432',
        ])
            ->assertOk()
            ->assertJsonPath('user.phone', '+2348098765432')
            ->assertJsonPath('user.is_phone_verified', true);

        $unlistedCustomer = User::factory()->create([
            'email' => 'unlisted@example.com',
            'phone' => '+2348022222222',
        ]);

        $this->actingAs($unlistedCustomer, 'sanctum')
            ->postJson('/api/v1/me/phone-verification/demo-code')
            ->assertNotFound();

        $this->postJson('/api/v1/me/phone-verification/simulate', [
            'phone' => '+2348033333333',
        ])->assertNotFound();
    }

    public function test_kyc_document_is_private_and_customer_response_only_exposes_last_four_digits(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $nationalId = UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf');
        $expectedDocumentSha256 = hash_file('sha256', $nationalId->getRealPath());

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => $nationalId,
                'consent' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('submission.id_last_four', '8901')
            ->assertJsonMissingPath('submission.id_number')
            ->assertJsonPath('submission.status', 'pending');
        $this->assertNull($customer->fresh()->phone_verified_at);

        $submission = KycSubmission::query()->firstOrFail();
        Storage::disk('private')->assertExists($submission->document_path);
        $this->assertSame($expectedDocumentSha256, $submission->document_sha256);
        $this->assertSame(
            $expectedDocumentSha256,
            hash('sha256', Storage::disk('private')->get($submission->document_path)),
        );
        $this->assertNotSame('12345678901', $submission->getRawOriginal('id_number'));
        $this->assertNotNull($submission->consented_at);
        $this->assertSame(KycSubmission::CONSENT_VERSION, $submission->consent_version);

        $this->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.id_last_four', '8901')
            ->assertJsonMissingPath('submission.id_number');

        $this->assertDatabaseHas('kyc_submissions', [
            'user_id' => $customer->id,
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'status' => 'pending',
        ]);
    }

    public function test_customer_kyc_timeline_shows_generic_reviewer_view_without_identity(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf'),
                'consent' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('submission.reviewer_viewed_at', null);

        $submission = KycSubmission::query()->firstOrFail();
        $submittedEvent = AuditLog::query()
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.submitted')
            ->firstOrFail();
        $this->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.submitted_at', $submittedEvent->created_at->toISOString());

        $viewedEvent = app(AuditLogger::class)->record($admin, 'kyc.record_viewed', $submission, null, [
            'status' => 'pending',
        ]);

        $this->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.reviewer_viewed_at', $viewedEvent->created_at->toISOString())
            ->assertJsonMissingPath('submission.reviewer_id')
            ->assertJsonMissingPath('submission.reviewer_name');

        $otherCustomer = User::factory()->create();
        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission', null);
    }

    public function test_resubmission_timeline_ignores_reviewer_views_from_previous_attempt(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf'),
                'consent' => true,
            ])
            ->assertCreated();

        $submission = KycSubmission::query()->firstOrFail();
        app(AuditLogger::class)->record($admin, 'kyc.record_viewed', $submission, null, [
            'status' => 'pending',
        ]);
        app(AuditLogger::class)->record($admin, 'kyc.security_check_updated', $submission, null, [
            'check_key' => 'document_complete',
            'result' => 'passed',
        ]);
        $submission->update([
            'status' => 'rejected',
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->postJson('/api/v1/me/kyc', [
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'national_id' => UploadedFile::fake()->create('replacement-id.pdf', 100, 'application/pdf'),
            'consent' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('submission.status', 'pending')
            ->assertJsonPath('submission.reviewer_viewed_at', null)
            ->assertJsonPath('submission.security_check_progress.checked_count', 0)
            ->assertJsonPath('submission.security_check_progress.total_count', 5);

        $this->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.reviewer_viewed_at', null);
    }

    public function test_kyc_submission_requires_consent_before_storing_a_document(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('consent');

        $this->assertDatabaseCount('kyc_submissions', 0);
        $this->assertSame([], Storage::disk('private')->allFiles('kyc/'.$customer->id));
    }

    public function test_non_customer_roles_cannot_access_customer_kyc_endpoints(): void
    {
        foreach ([UserRole::RIDER, UserRole::ADMIN] as $role) {
            $user = User::factory()->create([
                'role' => $role,
                'status' => UserStatus::ACTIVE,
            ]);

            $this->actingAs($user, 'sanctum')
                ->getJson('/api/v1/me/kyc')
                ->assertForbidden();

            $this->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf'),
            ])->assertForbidden();
        }

        $this->assertDatabaseCount('kyc_submissions', 0);
    }

    public function test_resubmission_replaces_and_removes_the_previous_private_document(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $previousPath = 'kyc/'.$customer->id.'/previous-id.pdf';
        Storage::disk('private')->put($previousPath, 'previous document');

        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => $previousPath,
            'status' => 'rejected',
            'consented_at' => now()->subDay(),
            'consent_version' => 'kyc-v0',
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('replacement-id.pdf', 100, 'application/pdf'),
                'consent' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('submission.status', 'pending');

        $this->assertDatabaseCount('kyc_submissions', 1);
        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertSame(KycSubmission::CONSENT_VERSION, $submission->fresh()->consent_version);
        $this->assertTrue($submission->fresh()->consented_at->isAfter(now()->subDay()));
        $this->assertNotSame($previousPath, $submission->fresh()->document_path);
        Storage::disk('private')->assertMissing($previousPath);
        Storage::disk('private')->assertExists($submission->fresh()->document_path);
    }

    public function test_uploaded_kyc_document_is_removed_when_database_write_fails(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('Database write failed.'));

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($customer, 'sanctum')->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf'),
                'consent' => true,
            ]);

            $this->fail('The database exception should be rethrown.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Database write failed.', $exception->getMessage());
        }

        $this->assertSame([], Storage::disk('private')->allFiles('kyc/'.$customer->id));
    }

    public function test_saved_places_are_owned_by_the_customer_and_have_one_default(): void
    {
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $place = SavedPlace::query()->create([
            'user_id' => $otherCustomer->id,
            'label' => 'Home',
            'address' => '12 Main Street',
            'latitude' => 8.8471,
            'longitude' => 7.8731,
            'is_default' => true,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/places', [
                'label' => 'Work',
                'address' => 'Office Road',
                'latitude' => 8.9,
                'longitude' => 7.9,
                'is_default' => true,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('saved_places', ['id' => $place->id, 'is_default' => true]);
        $this->assertSame(1, $customer->savedPlaces()->where('is_default', true)->count());

        $this->putJson('/api/v1/me/places/'.$place->id, [
            'label' => 'Changed',
            'address' => 'Other Road',
            'latitude' => 8.8,
            'longitude' => 7.8,
        ])->assertNotFound();
    }

    public function test_refund_details_are_owner_submitted_encrypted_and_passkey_gated_for_admin_read(): void
    {
        $customer = User::factory()->create([
            'email_verified_at' => now(),
            'phone' => '+2348012345678',
            'phone_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);
        KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => 'kyc/approved.pdf',
            'status' => 'approved',
        ]);
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $job = Job::factory()->create(['customer_id' => $customer->id]);
        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $customer->id,
            'provider' => 'paystack',
            'reference' => 'PKP-ACCOUNT-REFUND',
            'amount_kobo' => 100000,
            'currency' => 'NGN',
        ]);
        $refund = Refund::query()->create([
            'payment_id' => $payment->id,
            'job_id' => $job->id,
            'amount_kobo' => 100000,
            'reason' => 'Bank transfer required',
            'status' => 'processed',
            'created_by' => $admin->id,
        ]);
        $detailsRequest = RefundDetailsRequest::query()->create([
            'refund_id' => $refund->id,
            'user_id' => $customer->id,
            'requested_by' => $admin->id,
            'status' => 'requested',
            'request_note' => 'Please provide bank details for this refund.',
            'requested_at' => now(),
        ]);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.account_needs_action', true)
            ->assertJsonPath('data.open_refund_details_requests_count', 1)
            ->assertJsonPath('data.created_at', $customer->created_at->toISOString());

        $this->postJson('/api/v1/me/refund-details/'.$detailsRequest->id.'/submit', [
            'bank_name' => 'Example Bank',
            'account_name' => 'A Customer',
            'account_number' => '1234567890',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'submitted');

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.account_needs_action', false)
            ->assertJsonPath('data.open_refund_details_requests_count', 0);

        $detailsRequest->refresh();
        $this->assertNotSame('1234567890', $detailsRequest->getRawOriginal('account_number'));
        $this->getJson('/api/v1/me/refund-details')
            ->assertOk()
            ->assertJsonPath('requests.0.request_note', 'Please provide bank details for this refund.')
            ->assertJsonMissing(['account_number' => '1234567890']);

        $this->actingAs($admin)
            ->getJson('/admin/api/refund-details/'.$detailsRequest->id)
            ->assertForbidden();

        $this->withSession(['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'refund-details:'.$detailsRequest->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]])
            ->getJson('/admin/api/refund-details/'.$detailsRequest->id)
            ->assertOk()
            ->assertJsonPath('request.account_number', '1234567890');
    }

    public function test_admin_kyc_queue_masks_identifiers_and_document_access_requires_step_up(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $path = UploadedFile::fake()->create('identity.pdf', 100, 'application/pdf')->store('kyc/'.$customer->id, 'private');
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => $path,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/kyc')
            ->assertOk()
            ->assertJsonPath('rows.0.id_last_four', '8901')
            ->assertJsonPath('rows.0.document_available', true)
            ->assertJsonMissing(['id_number' => '12345678901'])
            ->assertJsonMissing(['document_path' => $path]);

        $this->getJson('/admin/api/kyc/'.$submission->id)->assertForbidden();
        $this->withSession(['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]])
            ->get('/admin/api/kyc/'.$submission->id.'/document')
            ->assertOk()
            ->assertDownload('customer-identity-document');

        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];
        $this->withSession($stepUp)
            ->getJson('/admin/api/kyc/'.$submission->id)
            ->assertOk()
            ->assertJsonPath('submission.id_last_four', '8901')
            ->assertJsonPath('submission.id_number', '12345678901')
            ->assertJsonPath('submission.security_checks.0.result', 'unchecked');

        $identifierAccess = AuditLog::query()
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.full_identifier_viewed')
            ->firstOrFail();
        $this->assertSame(['status' => 'pending'], $identifierAccess->after_values);
    }

    public function test_admin_passkey_registration_options_require_password_confirmation(): void
    {
        config(['services.webauthn.admin_origins' => ['http://localhost', 'http://localhost:8000', 'http://localhost:8001']]);
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
            'password' => Hash::make('admin-password'),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/passkey/options', ['password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->postJson('/admin/api/admin-security/passkey/options', ['password' => 'admin-password'])
            ->assertOk()
            ->assertJsonStructure(['options' => ['challenge', 'rp', 'user', 'pubKeyCredParams']])
            ->assertJsonPath('options.rp.id', 'localhost');
    }

    public function test_admin_passkey_rp_id_rejects_ip_address_origins(): void
    {
        config(['services.webauthn.admin_origins' => [
            'http://localhost:8001',
            'http://127.0.0.1:8001',
        ]]);
        $webauthn = app(AdminWebAuthnService::class);

        $this->assertSame('localhost', $webauthn->originFor('http://localhost:8001'));
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Passkeys require a hostname. Open the dashboard at http://localhost:8001.');

        $webauthn->originFor('http://127.0.0.1:8001');
    }

    public function test_local_admin_passkey_simulation_sets_a_scoped_step_up(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app['env'] = 'local';
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->withSession([])
            ->actingAs($admin)
            ->postJson('/admin/api/webauthn/simulate', [
                'purpose' => 'kyc:123',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Local passkey verification simulated.');

        $state = session()->get('admin.webauthn.step_up');
        $this->assertIsArray($state);
        $this->assertSame($admin->id, $state['admin_id']);
        $this->assertSame('kyc:123', $state['purpose']);
        $this->assertGreaterThanOrEqual(now()->timestamp, $state['expires_at']);

        $this->app['env'] = 'production';
        $this->withSession([])
            ->actingAs($admin)
            ->postJson('/admin/api/webauthn/simulate', [
                'purpose' => 'kyc:123',
            ])
            ->assertNotFound();
    }

    public function test_admin_can_request_refund_details_with_a_reason_and_cannot_duplicate_an_open_request(): void
    {
        Bus::fake();
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $job = Job::factory()->create(['customer_id' => $customer->id]);
        $payment = Payment::create([
            'job_id' => $job->id,
            'user_id' => $customer->id,
            'provider' => 'paystack',
            'reference' => 'PKP-REQUEST-DETAILS',
            'amount_kobo' => 100000,
            'currency' => 'NGN',
        ]);
        $refund = Refund::query()->create([
            'payment_id' => $payment->id,
            'job_id' => $job->id,
            'amount_kobo' => 100000,
            'reason' => 'Transfer required',
            'status' => 'processed',
            'created_by' => $admin->id,
        ]);
        DeviceToken::create([
            'user_id' => $customer->id,
            'token' => 'refund_request_device_token',
            'platform' => 'android',
        ]);
        $firebaseConfiguration = Mockery::mock(FirebaseConfiguration::class);
        $firebaseConfiguration->shouldReceive('credentialsPath')->once()->andReturn('test-service-account.json');
        $this->app->instance(FirebaseConfiguration::class, $firebaseConfiguration);

        $this->actingAs($admin)
            ->postJson('/admin/api/actions/refund.request-details/'.$refund->id, [
                'reason' => 'The payment provider cannot return funds to the original payment method.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'requested');

        $this->assertDatabaseHas('refund_details_requests', [
            'refund_id' => $refund->id,
            'user_id' => $customer->id,
            'request_note' => 'The payment provider cannot return funds to the original payment method.',
            'status' => 'requested',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'type' => CustomerAppNotification::class,
        ]);
        Bus::assertDispatched(SendCustomerPushNotification::class, fn (SendCustomerPushNotification $job): bool => $job->data['section'] === 'refunds');

        $this->postJson('/admin/api/actions/refund.request-details/'.$refund->id, [
            'reason' => 'Duplicate request',
        ])->assertUnprocessable();
    }

    public function test_admin_can_approve_pending_kyc_only_after_all_checks_pass_and_record_bound_step_up(): void
    {
        Bus::fake();
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => 'kyc/'.$customer->id.'/identity.pdf',
            'status' => 'pending',
        ]);
        DeviceToken::create([
            'user_id' => $customer->id,
            'token' => 'identity_review_device_token',
            'platform' => 'android',
        ]);
        $firebaseConfiguration = Mockery::mock(FirebaseConfiguration::class);
        $firebaseConfiguration->shouldReceive('credentialsPath')->once()->andReturn('test-service-account.json');
        $this->app->instance(FirebaseConfiguration::class, $firebaseConfiguration);
        $this->actingAs($admin)
            ->postJson('/admin/api/kyc/'.$submission->id.'/review', [
                'decision' => 'approved',
                'reason' => 'Identity card details match the submission.',
            ])
            ->assertForbidden();

        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];
        $this->actingAs($admin)->withSession($stepUp)
            ->getJson('/admin/api/kyc/'.$submission->id)
            ->assertOk();

        $this->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/review', [
                'decision' => 'approved',
                'reason' => 'Identity card details match the submission.',
            ])
            ->assertStatus(409);

        foreach ([
            'document_complete',
            'document_authentic',
            'name_match',
            'id_match',
            'id_current',
        ] as $checkKey) {
            $this->withSession(['admin.totp.step_up' => [
                'admin_id' => $admin->id,
                'purpose' => 'kyc:'.$submission->id,
                'expires_at' => now()->addMinute()->timestamp,
            ]])
                ->postJson('/admin/api/kyc/'.$submission->id.'/security-checks', [
                    'check_key' => $checkKey,
                    'result' => 'passed',
                ])
                ->assertOk();
        }

        $this->withSession(['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]])
            ->postJson('/admin/api/kyc/'.$submission->id.'/review', [
                'decision' => 'approved',
                'reason' => 'Identity checks are complete.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->assertDatabaseHas('kyc_submissions', [
            'id' => $submission->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'type' => CustomerAppNotification::class,
        ]);
        Bus::assertDispatched(SendCustomerPushNotification::class, fn (SendCustomerPushNotification $job): bool => $job->data['section'] === 'identity');
    }

    public function test_failed_kyc_check_blocks_approval_and_customer_only_sees_generic_progress(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => 'kyc/'.$customer->id.'/identity.pdf',
            'status' => 'pending',
        ]);
        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];

        $this->actingAs($admin)->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/security-checks', [
                'check_key' => 'document_authentic',
                'result' => 'failed',
            ])
            ->assertStatus(409);
        $this->actingAs($admin)->withSession($stepUp)
            ->getJson('/admin/api/kyc/'.$submission->id)
            ->assertOk();
        $this->actingAs($admin)->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/security-checks', [
                'check_key' => 'document_authentic',
                'result' => 'failed',
            ])
            ->assertOk()
            ->assertJsonPath('progress.checked_count', 1);

        $this->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/review', [
                'decision' => 'approved',
                'reason' => 'All checks are complete.',
            ])
            ->assertStatus(409);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.security_check_progress.checked_count', 1)
            ->assertJsonPath('submission.security_check_progress.total_count', 5)
            ->assertJsonPath('submission.security_check_progress.all_passed', false)
            ->assertJsonPath('submission.security_check_progress.on_hold', false)
            ->assertJsonMissingPath('submission.security_checks')
            ->assertJsonMissingPath('submission.id_number');

        foreach ([
            'document_complete',
            'name_match',
            'id_match',
            'id_current',
        ] as $checkKey) {
            $this->actingAs($admin)->withSession($stepUp)
                ->postJson('/admin/api/kyc/'.$submission->id.'/security-checks', [
                    'check_key' => $checkKey,
                    'result' => 'passed',
                ])
                ->assertOk();
        }
        $this->postJson('/admin/api/kyc/'.$submission->id.'/hold')
            ->assertOk()
            ->assertJsonPath('progress.on_hold', true);
        $this->postJson('/admin/api/kyc/'.$submission->id.'/review', [
            'decision' => 'rejected',
            'reason' => 'Please submit a clearer identity document.',
        ])->assertOk()->assertJsonPath('status', 'rejected');

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.status', 'rejected')
            ->assertJsonPath('submission.security_check_progress.on_hold', false);
    }

    public function test_admin_can_hold_failed_kyc_review_and_resume_it_with_a_check_update(): void
    {
        Bus::fake();
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => 'kyc/'.$customer->id.'/identity.pdf',
            'status' => 'pending',
        ]);
        DeviceToken::create([
            'user_id' => $customer->id,
            'token' => 'identity_hold_device_token',
            'platform' => 'android',
        ]);
        $firebaseConfiguration = Mockery::mock(FirebaseConfiguration::class);
        $firebaseConfiguration->shouldReceive('credentialsPath')->once()->andReturn('test-service-account.json');
        $this->app->instance(FirebaseConfiguration::class, $firebaseConfiguration);
        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];

        $this->actingAs($admin)->withSession($stepUp)
            ->getJson('/admin/api/kyc/'.$submission->id)
            ->assertOk();
        $this->actingAs($admin)->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/security-checks', [
                'check_key' => 'document_authentic',
                'result' => 'failed',
            ])
            ->assertOk();
        $this->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/hold')
            ->assertOk()
            ->assertJsonPath('progress.on_hold', true);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me/kyc')
            ->assertOk()
            ->assertJsonPath('submission.security_check_progress.on_hold', true)
            ->assertJsonMissingPath('submission.security_checks');

        $this->actingAs($admin)->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/security-checks', [
                'check_key' => 'document_authentic',
                'result' => 'passed',
            ])
            ->assertOk()
            ->assertJsonPath('progress.on_hold', false);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'type' => CustomerAppNotification::class,
        ]);
        $this->assertSame(1, $customer->notifications()->count());
        Bus::assertDispatched(SendCustomerPushNotification::class, fn (SendCustomerPushNotification $job): bool => $job->data['section'] === 'identity');
    }
}

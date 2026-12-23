<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\KycSubmission;
use App\Models\User;
use App\Notifications\CustomerAppNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminKycDocumentReplacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_downloads_the_exact_uploaded_document_after_integrity_verification(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $nationalId = UploadedFile::fake()->create('national-id.pdf', 100, 'application/pdf');
        $originalBytes = file_get_contents($nationalId->getRealPath());
        $expectedChecksum = hash('sha256', $originalBytes);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => $nationalId,
                'consent' => true,
            ])
            ->assertCreated();

        $submission = KycSubmission::query()->firstOrFail();
        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];

        $response = $this->actingAs($admin)
            ->withSession($stepUp)
            ->get('/admin/api/kyc/'.$submission->id.'/document');

        $response->assertOk()
            ->assertHeader('X-KYC-Document-Integrity', 'verified');
        $this->assertSame($originalBytes, $response->streamedContent());
        $this->assertSame($expectedChecksum, $submission->fresh()->document_sha256);
    }

    public function test_admin_download_refuses_a_document_that_no_longer_matches_its_checksum(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $path = 'kyc/'.$customer->id.'/identity.pdf';
        $originalBytes = 'original identity document';
        Storage::disk('private')->put($path, $originalBytes.' modified');
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => $path,
            'document_sha256' => hash('sha256', $originalBytes),
            'status' => 'pending',
        ]);
        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];

        $this->actingAs($admin)
            ->withSession($stepUp)
            ->get('/admin/api/kyc/'.$submission->id.'/document')
            ->assertStatus(409);

        $this->assertFalse(AuditLog::query()
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.document_downloaded')
            ->exists());
    }

    public function test_admin_download_marks_a_legacy_document_without_a_checksum_unverified(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $path = 'kyc/'.$customer->id.'/legacy-id.pdf';
        Storage::disk('private')->put($path, 'legacy identity document');
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => $path,
            'status' => 'pending',
        ]);
        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];

        $this->actingAs($admin)
            ->withSession($stepUp)
            ->get('/admin/api/kyc/'.$submission->id.'/document')
            ->assertOk()
            ->assertHeader('X-KYC-Document-Integrity', 'unverified');
    }

    public function test_admin_can_request_a_replacement_for_a_missing_pending_document_and_customer_can_resubmit(): void
    {
        Storage::fake('private');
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
            'document_path' => 'kyc/'.$customer->id.'/missing-id.pdf',
            'status' => 'pending',
        ]);
        $stepUp = ['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]];

        $this->actingAs($admin)->getJson('/admin/api/sections/kyc')
            ->assertOk()
            ->assertJsonPath('rows.0.document_available', false);

        $this->actingAs($admin)->withSession($stepUp)
            ->postJson('/admin/api/kyc/'.$submission->id.'/replacement-request', [
                'reason' => 'The document is unavailable. Please upload it again.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'rejected');

        $this->assertDatabaseHas('kyc_submissions', [
            'id' => $submission->id,
            'status' => 'rejected',
            'reviewed_by' => $admin->id,
            'review_note' => 'The document is unavailable. Please upload it again.',
        ]);
        $this->assertTrue(AuditLog::query()
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.document_replacement_requested')
            ->exists());
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'type' => CustomerAppNotification::class,
        ]);

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/kyc', [
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'national_id' => UploadedFile::fake()->create('replacement-id.pdf', 100, 'application/pdf'),
                'consent' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('submission.id', $submission->id)
            ->assertJsonPath('submission.status', 'pending')
            ->assertJsonPath('submission.security_check_progress.checked_count', 0);

        $this->assertSame('pending', $submission->fresh()->status);
        Storage::disk('private')->assertExists($submission->fresh()->document_path);
    }

    public function test_replacement_request_requires_record_bound_step_up_and_a_missing_file(): void
    {
        Storage::fake('private');
        $customer = User::factory()->create();
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $path = 'kyc/'.$customer->id.'/identity.pdf';
        Storage::disk('private')->put($path, 'identity document');
        $submission = KycSubmission::query()->create([
            'user_id' => $customer->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_number_digest' => hash_hmac('sha256', '12345678901', (string) config('app.key')),
            'document_path' => $path,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/kyc/'.$submission->id.'/replacement-request', [
                'reason' => 'Please upload a replacement.',
            ])
            ->assertForbidden();

        $this->withSession(['admin.totp.step_up' => [
            'admin_id' => $admin->id,
            'purpose' => 'kyc:'.$submission->id,
            'expires_at' => now()->addMinute()->timestamp,
        ]])
            ->postJson('/admin/api/kyc/'.$submission->id.'/replacement-request', [
                'reason' => 'Please upload a replacement.',
            ])
            ->assertStatus(409);

        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertFalse(AuditLog::query()
            ->where('subject_id', $submission->id)
            ->where('action', 'kyc.document_replacement_requested')
            ->exists());
    }
}

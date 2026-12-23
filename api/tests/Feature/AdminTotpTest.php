<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\TestCase;

class AdminTotpTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_setup_enable_and_verify_totp(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/setup', ['password' => 'correct-test-password'])
            ->assertOk()
            ->assertJsonStructure(['secret', 'qr']);

        $secret = session('admin.totp.setup_secret');
        $this->assertIsString($secret);

        $google2fa = new Google2FA;
        $code = $google2fa->getCurrentOtp($secret);

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/enable', ['code' => $code])
            ->assertOk();

        $admin->refresh();
        $this->assertNotNull($admin->admin_totp_enabled_at);
        $this->assertIsString($admin->admin_totp_secret);

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/verify', [
                'purpose' => 'kyc:123',
                'code' => $google2fa->getCurrentOtp($admin->admin_totp_secret),
            ])
            ->assertOk();
    }

    public function test_totp_rejects_wrong_code_and_purpose(): void
    {
        $admin = $this->admin();
        $secret = (new Google2FA)->generateSecretKey();
        $admin->forceFill([
            'admin_totp_secret' => $secret,
            'admin_totp_enabled_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/verify', [
                'purpose' => 'kyc:123',
                'code' => '000000',
            ])
            ->assertUnprocessable();

        $google2fa = new Google2FA;
        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/verify', [
                'purpose' => 'unexpected-purpose',
                'code' => $google2fa->getCurrentOtp($secret),
            ])
            ->assertUnprocessable();
    }

    public function test_totp_code_cannot_be_replayed_in_session_window(): void
    {
        $admin = $this->admin();
        $secret = (new Google2FA)->generateSecretKey();
        $admin->forceFill([
            'admin_totp_secret' => $secret,
            'admin_totp_enabled_at' => now(),
        ])->save();

        $google2fa = new Google2FA;
        $code = $google2fa->getCurrentOtp($secret);

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/verify', [
                'purpose' => 'app-content:publish',
                'code' => $code,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/verify', [
                'purpose' => 'app-content:publish',
                'code' => $code,
            ])
            ->assertUnprocessable();
    }

    public function test_enabled_totp_requires_explicit_reset_confirmations(): void
    {
        $admin = $this->admin();
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $admin->forceFill([
            'admin_totp_secret' => $secret,
            'admin_totp_enabled_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/setup', [
                'password' => 'correct-test-password',
            ])
            ->assertConflict();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/setup', [
                'password' => 'correct-test-password',
                'reset' => true,
                'code' => $google2fa->getCurrentOtp($secret),
                'reset_confirmed' => true,
                'reset_confirmed_again' => true,
            ])
            ->assertOk()
            ->assertJsonStructure(['secret', 'qr']);
    }

    public function test_admin_can_reverify_and_delete_totp(): void
    {
        $admin = $this->admin();
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $admin->forceFill([
            'admin_totp_secret' => $secret,
            'admin_totp_enabled_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/verify', [
                'purpose' => 'admin-security:reverify',
                'code' => $google2fa->getCurrentOtp($secret),
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson('/admin/api/admin-security/totp/delete', [
                'password' => 'correct-test-password',
                'code' => $google2fa->getCurrentOtp($secret),
                'confirmed' => true,
            ])
            ->assertOk();

        $admin->refresh();
        $this->assertNull($admin->admin_totp_secret);
        $this->assertNull($admin->admin_totp_enabled_at);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
            'password' => 'correct-test-password',
        ]);
    }
}

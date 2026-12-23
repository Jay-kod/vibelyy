<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProvisionAdminUserTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PASSWORD = 'ProvisionAdminTestPass123!';

    public function test_production_admin_requires_confirmation_and_hidden_password_prompts(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('admin:provision --confirm-production')
            ->expectsConfirmation('This creates a full-access administrator in production. Continue?', 'yes')
            ->expectsQuestion('Admin email', 'operations@example.com')
            ->expectsQuestion('Admin name', 'Operations Test')
            ->expectsQuestion('Password (minimum 12 characters)', self::TEST_PASSWORD)
            ->expectsQuestion('Confirm password', self::TEST_PASSWORD)
            ->expectsOutputToContain('Administrator account created.')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'operations@example.com')->firstOrFail();

        $this->assertSame(UserRole::ADMIN, $admin->role);
        $this->assertSame(UserStatus::ACTIVE, $admin->status);
        $this->assertTrue(Hash::check(self::TEST_PASSWORD, $admin->password));
    }

    public function test_production_admin_command_refuses_to_change_an_existing_account(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $existing = User::factory()->create([
            'email' => 'existing@example.com',
            'name' => 'Existing Customer',
            'role' => UserRole::CUSTOMER,
            'password' => 'ExistingAccountPass123!',
        ]);

        $this->artisan('admin:provision --confirm-production')
            ->expectsConfirmation('This creates a full-access administrator in production. Continue?', 'yes')
            ->expectsQuestion('Admin email', $existing->email)
            ->expectsOutputToContain('An account already uses this email. No account was changed.')
            ->assertFailed();

        $this->assertSame(UserRole::CUSTOMER, $existing->fresh()->role);
        $this->assertSame('Existing Customer', $existing->fresh()->name);
    }

    public function test_production_admin_command_requires_production_and_explicit_confirmation(): void
    {
        $this->artisan('admin:provision --confirm-production')
            ->expectsOutputToContain('This command is available only in the production environment.')
            ->assertFailed();

        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('admin:provision')
            ->expectsOutputToContain('Pass --confirm-production')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_production_admin_command_rejects_mismatched_password_confirmation(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->artisan('admin:provision --confirm-production')
            ->expectsConfirmation('This creates a full-access administrator in production. Continue?', 'yes')
            ->expectsQuestion('Admin email', 'operations@example.com')
            ->expectsQuestion('Admin name', 'Operations Test')
            ->expectsQuestion('Password (minimum 12 characters)', self::TEST_PASSWORD)
            ->expectsQuestion('Confirm password', 'DifferentPassword123!')
            ->expectsOutputToContain('The password confirmation does not match.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'operations@example.com']);
    }
}

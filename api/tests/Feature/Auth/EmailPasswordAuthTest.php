<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\BrevoVerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailPasswordAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_then_verify_email_and_login_with_password(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Email Customer',
            'email' => 'Email.Customer@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Your account was created. Check your email for a verification link before signing in.');

        $user = User::query()->where('email', 'email.customer@example.com')->firstOrFail();

        $this->assertNull($user->google_id);
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, BrevoVerifyEmail::class);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => 'email.customer@example.com',
            'password' => 'StrongPass123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $this->get($verificationUrl)
            ->assertRedirect(rtrim(config('app.frontend_url'), '/').'/login?verified=1');

        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => 'EMAIL.CUSTOMER@example.com',
            'password' => 'StrongPass123',
            'device_name' => 'Browser',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'email.customer@example.com')
            ->assertJsonPath('is_profile_complete', false)
            ->assertJsonStructure(['token', 'user', 'is_profile_complete']);
    }

    public function test_email_login_rejects_an_incorrect_password_without_revealing_account_details(): void
    {
        $user = User::factory()->create([
            'email' => 'password@example.com',
            'password' => 'correct-password',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_customer_can_request_and_complete_a_password_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'password' => 'old-password',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/password/forgot', [
            'email' => 'RESET@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'If a customer account exists for that email, a password reset link has been sent.');

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'reset@example.com',
            'token' => $token,
            'password' => 'NewStrongPass123!',
            'password_confirmation' => 'NewStrongPass123!',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Your password has been reset. You can now sign in.');

        $this->assertTrue(Hash::check('NewStrongPass123!', $user->fresh()->password));

        $this->postJson('/api/v1/auth/email/login', [
            'email' => 'reset@example.com',
            'password' => 'NewStrongPass123!',
        ])
            ->assertOk();
    }

    public function test_registration_rejects_an_existing_email_even_when_the_account_is_soft_deleted(): void
    {
        $existing = User::factory()->create([
            'email' => 'existing@example.com',
        ]);
        $existing->delete();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Customer',
            'email' => 'existing@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_a_password_below_the_strength_threshold(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak Password Customer',
            'email' => 'weak@example.com',
            'password' => 'weak-password',
            'password_confirmation' => 'weak-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'weak@example.com']);
    }

    public function test_password_reset_rejects_a_password_below_the_strength_threshold(): void
    {
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'reset@example.com',
            'token' => 'unused-token',
            'password' => 'weak-password',
            'password_confirmation' => 'weak-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_local_simulated_verification_marks_the_email_and_signs_in(): void
    {
        $this->app['env'] = 'local';
        $user = User::factory()->create([
            'email' => 'simulate@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => 'SIMULATE@example.com',
            'password' => 'StrongPass123',
            'device_name' => 'Browser',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'simulate@example.com')
            ->assertJsonPath('user.is_email_verified', true)
            ->assertJsonStructure(['token', 'user', 'is_profile_complete']);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_simulated_verification_requires_the_correct_password_and_local_environment(): void
    {
        $this->app['env'] = 'local';
        $user = User::factory()->create([
            'email' => 'simulate-wrong-password@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => $user->email,
            'password' => 'WrongPassword123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertNull($user->fresh()->email_verified_at);

        $this->app['env'] = 'production';
        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => $user->email,
            'password' => 'StrongPass123',
        ])
            ->assertNotFound();
    }

    public function test_prototype_email_simulation_is_limited_to_configured_customer_emails(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'pikit.verification_simulation.enabled' => true,
            'pikit.verification_simulation.emails' => ['prototype@example.com'],
        ]);

        $allowedCustomer = User::factory()->create([
            'email' => 'prototype@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => 'PROTOTYPE@example.com',
            'password' => 'StrongPass123',
        ])
            ->assertOk()
            ->assertJsonPath('user.is_email_verified', true);

        $this->assertNotNull($allowedCustomer->fresh()->email_verified_at);

        $otherCustomer = User::factory()->create([
            'email' => 'other@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => $otherCustomer->email,
            'password' => 'StrongPass123',
        ])->assertNotFound();

        $this->assertNull($otherCustomer->fresh()->email_verified_at);
    }

    public function test_approved_rider_can_login_and_reset_password_while_admin_is_rejected(): void
    {
        Notification::fake();

        $rider = User::factory()->create([
            'role' => UserRole::RIDER,
            'email' => 'rider.login@example.com',
            'password' => 'RiderPass123',
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'email' => 'admin.blocked@example.com',
            'password' => 'AdminPass123',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $rider->email,
            'password' => 'RiderPass123',
        ])
            ->assertOk()
            ->assertJsonPath('user.role', UserRole::RIDER->value)
            ->assertJsonPath('is_profile_complete', true);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/password/forgot', [
            'email' => $rider->email,
        ])->assertOk();
        Notification::assertSentTo($rider, ResetPassword::class);

        $token = Password::broker()->createToken($rider);
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => $rider->email,
            'token' => $token,
            'password' => 'NewRiderPass123!',
            'password_confirmation' => 'NewRiderPass123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewRiderPass123!', $rider->fresh()->password));
    }
}

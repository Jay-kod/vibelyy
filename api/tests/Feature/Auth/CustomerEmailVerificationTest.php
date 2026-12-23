<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\Job;
use App\Models\User;
use App\Models\UserGoogleIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomerEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com',
            'services.google.client_id_android' => null,
            'services.google.client_id_ios' => null,
        ]);

        $this->customer = User::factory()->create([
            'google_id' => 'google_current_identity',
            'email' => 'current@example.com',
            'email_verified_at' => now()->subYear(),
            'email_contact_consented' => true,
        ]);
        UserGoogleIdentity::query()->create([
            'user_id' => $this->customer->id,
            'google_id' => $this->customer->google_id,
            'email' => $this->customer->email,
        ]);
    }

    public function test_customer_can_grant_and_withdraw_email_contact_consent(): void
    {
        $this->customer->forceFill([
            'email_contact_consented' => false,
            'email_contact_consent_updated_at' => null,
            'email_contact_consent_version' => null,
        ])->save();

        $this->actingAs($this->customer, 'sanctum')
            ->patchJson('/api/v1/me/email-consent', ['consented' => true])
            ->assertOk()
            ->assertJsonPath('user.email_contact_consented', true)
            ->assertJsonPath('user.email_contact_consent_version', 'email-contact-v1')
            ->assertJsonPath('message', 'Your email contact consent has been saved.');

        $this->assertNotNull($this->customer->fresh()->email_contact_consent_updated_at);
        $this->assertSame('email-contact-v1', $this->customer->fresh()->email_contact_consent_version);

        $this->actingAs($this->customer, 'sanctum')
            ->patchJson('/api/v1/me/email-consent', ['consented' => false])
            ->assertOk()
            ->assertJsonPath('user.email_contact_consented', false)
            ->assertJsonPath('user.email_contact_consent_version', 'email-contact-v1')
            ->assertJsonPath('message', 'Your email contact consent has been withdrawn.');

        $this->assertNotNull($this->customer->fresh()->email_contact_consent_updated_at);
    }

    public function test_reverification_and_email_change_require_current_consent(): void
    {
        $this->customer->forceFill(['email_contact_consented' => false])->save();
        Http::fake();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/reverify', ['id_token' => 'unused-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['consent']);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'unused-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['consent']);

        Http::assertNothingSent();
    }

    public function test_non_customer_accounts_cannot_update_email_contact_consent(): void
    {
        $rider = User::factory()->create([
            'role' => UserRole::RIDER,
            'email_contact_consented' => false,
        ]);

        $this->actingAs($rider, 'sanctum')
            ->patchJson('/api/v1/me/email-consent', ['consented' => true])
            ->assertForbidden();

        $this->assertFalse($rider->fresh()->email_contact_consented);
    }

    public function test_customer_can_reverify_the_current_google_email_at_any_time(): void
    {
        $this->fakeGoogleToken('same-email-token', $this->customer->google_id, $this->customer->email);

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/reverify', ['id_token' => 'same-email-token'])
            ->assertOk()
            ->assertJsonPath('user.email', $this->customer->email)
            ->assertJsonPath('message', 'Your current Google email has been verified again.');

        $this->assertTrue($this->customer->fresh()->email_verified_at->isToday());
        $this->assertNull($this->customer->fresh()->email_changed_at);
    }

    public function test_customer_can_change_google_email_and_keep_the_same_pikit_account(): void
    {
        $job = Job::factory()->create(['customer_id' => $this->customer->id]);
        $this->fakeGoogleToken('new-email-token', 'google_new_identity', 'new@example.com');

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'new-email-token'])
            ->assertOk()
            ->assertJsonPath('user.id', $this->customer->id)
            ->assertJsonPath('user.google_id', 'google_new_identity')
            ->assertJsonPath('user.email', 'new@example.com')
            ->assertJsonPath('user.is_email_verified', true);

        $this->assertSame($this->customer->id, $job->fresh()->customer_id);
        $this->assertNotNull($this->customer->fresh()->email_changed_at);
        $this->assertDatabaseHas('user_google_identities', [
            'user_id' => $this->customer->id,
            'google_id' => 'google_current_identity',
        ]);
        $this->assertNotNull(UserGoogleIdentity::query()
            ->where('google_id', 'google_current_identity')
            ->value('retired_at'));
        $this->assertDatabaseHas('user_google_identities', [
            'user_id' => $this->customer->id,
            'google_id' => 'google_new_identity',
            'email' => 'new@example.com',
            'retired_at' => null,
        ]);
    }

    public function test_replaced_google_identity_cannot_create_a_second_account(): void
    {
        Http::fake(function (HttpRequest $request) {
            $identity = $request['id_token'] === 'new-email-token'
                ? ['sub' => 'google_new_identity', 'email' => 'new@example.com']
                : ['sub' => 'google_current_identity', 'email' => 'current@example.com'];

            return Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'pikit-web-client-id.apps.googleusercontent.com',
                'sub' => $identity['sub'],
                'email' => $identity['email'],
                'email_verified' => 'true',
                'name' => 'Email Test Customer',
                'exp' => (string) (time() + 3600),
            ], 200);
        });

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'new-email-token'])
            ->assertOk();

        $this->postJson('/api/v1/auth/google', ['id_token' => 'old-email-token'])
            ->assertForbidden();

        $this->postJson('/api/v1/auth/google', ['id_token' => 'new-email-token'])
            ->assertOk()
            ->assertJsonPath('user.id', $this->customer->id)
            ->assertJsonPath('user.email', 'new@example.com');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_different_email_cannot_be_changed_again_during_the_six_month_cooldown(): void
    {
        $this->customer->forceFill(['email_changed_at' => now()->subMonths(5)])->save();
        $this->fakeGoogleToken('new-email-token', 'google_new_identity', 'new@example.com');

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'new-email-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('current@example.com', $this->customer->fresh()->email);
        $this->assertDatabaseMissing('user_google_identities', [
            'google_id' => 'google_new_identity',
        ]);
    }

    public function test_customer_can_change_email_after_the_six_month_cooldown(): void
    {
        $this->customer->forceFill([
            'email_changed_at' => now()->subMonthsNoOverflow(6)->subMinute(),
        ])->save();
        $this->fakeGoogleToken('new-email-token', 'google_new_identity', 'new@example.com');

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'new-email-token'])
            ->assertOk()
            ->assertJsonPath('user.email', 'new@example.com');
    }

    public function test_google_login_does_not_silently_change_the_account_email(): void
    {
        $this->fakeGoogleToken('same-identity-new-email-token', $this->customer->google_id, 'changed@example.com');

        $this->postJson('/api/v1/auth/google', ['id_token' => 'same-identity-new-email-token'])
            ->assertOk()
            ->assertJsonPath('user.email', 'current@example.com')
            ->assertJsonPath('user.email_change_available_at', null);

        $this->assertSame('current@example.com', $this->customer->fresh()->email);
        $this->assertNull($this->customer->fresh()->email_changed_at);
    }

    public function test_an_email_linked_to_another_pikit_account_cannot_be_used(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
            'google_id' => 'google_other_identity',
        ]);
        $this->fakeGoogleToken('taken-email-token', 'google_new_identity', 'taken@example.com');

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'taken-email-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('current@example.com', $this->customer->fresh()->email);
    }

    public function test_email_from_a_soft_deleted_account_cannot_be_reused(): void
    {
        User::factory()->create([
            'email' => 'deleted@example.com',
            'google_id' => 'google_deleted_identity',
        ])->delete();
        $this->fakeGoogleToken('deleted-email-token', 'google_new_identity', 'deleted@example.com');

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'deleted-email-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('current@example.com', $this->customer->fresh()->email);
    }

    public function test_email_change_cannot_use_another_customers_google_identity(): void
    {
        $other = User::factory()->create([
            'email' => 'other@example.com',
            'google_id' => 'google_other_identity',
        ]);
        UserGoogleIdentity::query()->create([
            'user_id' => $other->id,
            'google_id' => $other->google_id,
            'email' => $other->email,
        ]);
        $this->fakeGoogleToken('other-identity-token', $other->google_id, 'replacement@example.com');

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'other-identity-token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertSame('current@example.com', $this->customer->fresh()->email);
    }

    public function test_non_customer_accounts_cannot_change_sign_in_email(): void
    {
        $rider = User::factory()->create([
            'role' => UserRole::RIDER,
            'google_id' => 'google_rider_identity',
            'email' => 'rider@example.com',
        ]);
        Http::fake();

        $this->actingAs($rider, 'sanctum')
            ->postJson('/api/v1/me/email/change', ['id_token' => 'unused-token'])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    private function fakeGoogleToken(string $token, string $googleId, string $email): void
    {
        Http::fake(function (HttpRequest $request) use ($token, $googleId, $email) {
            if ($request['id_token'] !== $token) {
                return Http::response(['error_description' => 'Invalid Value'], 400);
            }

            return Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'pikit-web-client-id.apps.googleusercontent.com',
                'sub' => $googleId,
                'email' => $email,
                'email_verified' => 'true',
                'name' => 'Email Test Customer',
                'exp' => (string) (time() + 3600),
            ], 200);
        });
    }
}

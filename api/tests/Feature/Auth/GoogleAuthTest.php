<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\IntegrationCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id_web' => null,
            'services.google.client_id_android' => null,
            'services.google.client_id_ios' => null,
        ]);
    }

    public function test_google_login_requires_id_token(): void
    {
        $response = $this->postJson('/api/v1/auth/google', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_token']);
    }

    public function test_google_login_rejects_invalid_token(): void
    {
        config(['services.google.client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com']);
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'error_description' => 'Invalid Value',
            ], 400),
        ]);

        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'invalid_token_sample',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_token']);
    }

    public function test_google_login_registers_new_user_and_issues_token(): void
    {
        config(['services.google.client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com']);
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'pikit-web-client-id.apps.googleusercontent.com',
                'sub' => 'google_sub_123456789',
                'email' => 'jay@example.com',
                'email_verified' => 'true',
                'name' => 'Jay Developer',
                'picture' => 'https://example.com/avatar.jpg',
                'exp' => (string) (time() + 3600),
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'valid_mock_token',
            'device_name' => 'Pixel 7',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id',
                    'google_id',
                    'name',
                    'email',
                    'avatar_url',
                    'role',
                    'status',
                    'is_profile_complete',
                ],
                'is_profile_complete',
            ])
            ->assertJson([
                'is_profile_complete' => false,
                'user' => [
                    'email' => 'jay@example.com',
                    'role' => UserRole::CUSTOMER->value,
                    'status' => UserStatus::ACTIVE->value,
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'google_id' => 'google_sub_123456789',
            'email' => 'jay@example.com',
            'name' => 'Jay Developer',
        ]);
    }

    public function test_saved_web_client_id_overrides_the_environment_for_audience_validation(): void
    {
        config(['services.google.client_id_web' => 'pikit-env-web.apps.googleusercontent.com']);
        app(IntegrationCredentialService::class)->saveGoogleClientIds(
            'pikit-saved-web.apps.googleusercontent.com',
            '',
            '',
        );
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'pikit-saved-web.apps.googleusercontent.com',
                'sub' => 'google_saved_audience_user',
                'email' => 'saved-audience@example.com',
                'email_verified' => 'true',
                'exp' => (string) (time() + 3600),
            ], 200),
        ]);

        $this->postJson('/api/v1/auth/google', ['id_token' => 'saved_audience_token'])
            ->assertOk()
            ->assertJsonPath('user.email', 'saved-audience@example.com');
    }

    public function test_google_login_rejects_a_suspended_customer(): void
    {
        config(['services.google.client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com']);
        User::factory()->create([
            'google_id' => 'google_sub_suspended',
            'email' => 'suspended@example.com',
            'status' => UserStatus::SUSPENDED,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'pikit-web-client-id.apps.googleusercontent.com',
                'sub' => 'google_sub_suspended',
                'email' => 'suspended@example.com',
                'email_verified' => 'true',
                'name' => 'Suspended Customer',
                'exp' => (string) (time() + 3600),
            ], 200),
        ]);

        $this->postJson('/api/v1/auth/google', [
            'id_token' => 'valid_mock_token',
        ])->assertForbidden()
            ->assertJson(['message' => 'This account is suspended. Contact support to restore access.']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_login_requires_a_configured_web_client_id(): void
    {
        Http::fake();

        $this->postJson('/api/v1/auth/google', ['id_token' => 'valid_mock_token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');

        Http::assertNothingSent();
    }

    public function test_public_google_runtime_config_returns_only_the_web_client_id(): void
    {
        config([
            'services.google.client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com',
            'services.google.client_id_android' => 'pikit-android-client-id.apps.googleusercontent.com',
            'services.google.client_id_ios' => 'pikit-ios-client-id.apps.googleusercontent.com',
        ]);

        $this->getJson('/api/v1/google-auth-config')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('web_client_id', 'pikit-web-client-id.apps.googleusercontent.com')
            ->assertDontSee('pikit-android-client-id.apps.googleusercontent.com')
            ->assertDontSee('pikit-ios-client-id.apps.googleusercontent.com');
    }

    public function test_google_login_rejects_a_token_with_an_unconfigured_audience(): void
    {
        config(['services.google.client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com']);
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'aud' => 'another-app.apps.googleusercontent.com',
                'sub' => 'google_sub_123456789',
                'email' => 'jay@example.com',
                'email_verified' => 'true',
                'exp' => (string) (time() + 3600),
            ], 200),
        ]);

        $this->postJson('/api/v1/auth/google', ['id_token' => 'wrong_audience_token'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create([
            'google_id' => 'sub_987654321',
            'email' => 'logout_test@example.com',
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout');

        $response->assertOk()
            ->assertJson(['message' => 'Logged out successfully.']);

        $this->assertCount(0, $user->fresh()->tokens);
    }
}

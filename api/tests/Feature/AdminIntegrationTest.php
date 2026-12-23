<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Depot;
use App\Models\Setting;
use App\Models\User;
use App\Services\IntegrationCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class AdminIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_service_area_state_and_map_center(): void
    {
        $admin = $this->createAdmin();
        $depot = Depot::factory()->create();

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/dashboard')
            ->assertOk()
            ->assertJsonPath('service_areas.status', 'not_configured')
            ->assertJsonPath('service_areas.areas', []);

        Setting::set('service_areas', json_encode([
            [
                'name' => 'Central Keffi',
                'coordinates' => [[8.8, 7.8], [8.9, 7.8], [8.9, 7.9], [8.8, 7.8]],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->getJson('/admin/api/sections/dashboard')
            ->assertOk()
            ->assertJsonPath('service_areas.status', 'configured')
            ->assertJsonPath('service_areas.areas.0.name', 'Central Keffi')
            ->assertJsonPath('service_areas.map_center.0', (float) $depot->lat)
            ->assertJsonPath('service_areas.map_center.1', (float) $depot->lng);

        Setting::set('service_areas', 'invalid');

        $this->getJson('/admin/api/sections/dashboard')
            ->assertOk()
            ->assertJsonPath('service_areas.status', 'invalid')
            ->assertJsonPath('service_areas.areas', []);
    }

    public function test_integrations_overview_reports_status_without_exposing_credentials(): void
    {
        $admin = $this->createAdmin();
        config([
            'services.google_maps.routes_api_key' => 'google-routes-secret',
            'paystack.secret_key' => 'paystack-secret',
            'paystack.public_key' => 'paystack-public',
            'services.google.client_id_web' => 'google-web-client-id',
            'services.google.client_id_android' => null,
            'services.google.client_id_ios' => null,
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/integrations')
            ->assertOk()
            ->assertJsonPath('categories.0.id', 'maps')
            ->assertJsonPath('categories.0.name', 'Maps & location')
            ->assertJsonPath('integrations.0.status', 'configured')
            ->assertJsonPath('integrations.0.category', 'maps')
            ->assertJsonPath('integrations.1.status', 'configured')
            ->assertJsonPath('integrations.2.status', 'configured')
            ->assertJsonPath('integrations.3.status', 'not_configured')
            ->assertJsonPath('integrations.4.status', 'not_configured')
            ->assertJsonPath('integrations.5.category', 'maps')
            ->assertJsonPath('integrations.6.id', 'brevo-email')
            ->assertJsonPath('integrations.6.status', 'not_configured')
            ->assertJsonPath('integrations.6.testable', false)
            ->assertDontSee('google-routes-secret')
            ->assertDontSee('paystack-secret')
            ->assertDontSee('paystack-public')
            ->assertDontSee('google-web-client-id');
    }

    public function test_brevo_settings_are_encrypted_write_only_and_require_totp(): void
    {
        $admin = $this->createAdmin();
        $apiKey = 'xkeysib-test-brevo-api-key-not-real-123456';
        $senderEmail = 'verified-sender@example.test';
        $senderName = 'Pikit';
        $payload = [
            'api_key' => $apiKey,
            'sender_email' => $senderEmail,
            'sender_name' => $senderName,
        ];

        $this->actingAs($admin)
            ->postJson('/admin/api/actions/brevo.email', $payload)
            ->assertForbidden();

        $this->withSession($this->adminActionStepUp($admin, 'brevo.email'))
            ->postJson('/admin/api/actions/brevo.email', $payload)
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertDontSee($apiKey);

        foreach ([
            IntegrationCredentialService::BREVO_API_KEY => $apiKey,
            IntegrationCredentialService::BREVO_SENDER_EMAIL => $senderEmail,
            IntegrationCredentialService::BREVO_SENDER_NAME => $senderName,
        ] as $settingKey => $plainTextValue) {
            $encryptedValue = Setting::get($settingKey);
            $this->assertIsString($encryptedValue);
            $this->assertNotSame($plainTextValue, $encryptedValue);
            $this->assertSame($plainTextValue, Crypt::decryptString($encryptedValue));
        }

        $this->getJson('/admin/api/integrations/credentials')
            ->assertOk()
            ->assertJsonPath('credentials.brevo-email.api_key_configured', true)
            ->assertJsonPath('credentials.brevo-email.api_key_masked', '••••3456')
            ->assertJsonPath('credentials.brevo-email.sender_email', $senderEmail)
            ->assertJsonPath('credentials.brevo-email.sender_name', $senderName)
            ->assertJsonMissingPath('credentials.brevo-email.api_key')
            ->assertDontSee($apiKey)
            ->assertDontSee(Setting::get(IntegrationCredentialService::BREVO_API_KEY));

        $this->getJson('/admin/api/sections/integrations')
            ->assertOk()
            ->assertJsonPath('integrations.6.status', 'configured')
            ->assertJsonPath('integrations.6.testable', false)
            ->assertDontSee($apiKey);

        $audit = AuditLog::query()->where('action', 'brevo.email_settings_updated')->firstOrFail();
        $auditJson = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($apiKey, $auditJson);
        $this->assertStringNotContainsString($senderEmail, $auditJson);
    }

    public function test_email_api_page_reports_setup_state_without_exposing_credentials(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin)
            ->getJson('/admin/api/sections/email-api')
            ->assertOk()
            ->assertJsonPath('title', 'Email API')
            ->assertJsonPath('status', 'not_configured')
            ->assertJsonPath('testable', false)
            ->assertDontSee('api_key');

        app(IntegrationCredentialService::class)->saveBrevoEmailSettings(
            'xkeysib-test-email-api-page-api-key-123456',
            'verified-sender@example.test',
            'Pikit',
        );

        $this->getJson('/admin/api/sections/email-api')
            ->assertOk()
            ->assertJsonPath('status', 'configured')
            ->assertJsonPath('testable', true)
            ->assertDontSee('xkeysib-test-email-api-page-api-key-123456');

        $this->get('/admin/email-api')->assertOk();
    }

    public function test_brevo_connection_test_and_verification_email_use_the_saved_api_key(): void
    {
        $admin = $this->createAdmin();
        $apiKey = 'xkeysib-test-brevo-verification-api-key-123456';
        app(IntegrationCredentialService::class)->saveBrevoEmailSettings(
            $apiKey,
            'verified-sender@example.test',
            'Pikit',
        );
        Http::fake([
            'https://api.brevo.com/v3/account' => Http::response(['email' => 'account@example.test']),
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<test-message-id>'], 201),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/integrations/brevo-email/test')
            ->assertOk()
            ->assertJsonPath('provider', 'brevo-email')
            ->assertJsonPath('success', true)
            ->assertSee('No email was sent by this test.')
            ->assertDontSee($apiKey);

        $user = User::factory()->create([
            'email' => 'verify-brevo@example.test',
            'email_verified_at' => null,
        ]);
        $user->sendEmailVerificationNotification();

        Http::assertSent(function (HttpRequest $request) use ($apiKey, $user): bool {
            if ($request->url() !== 'https://api.brevo.com/v3/smtp/email'
                || ! $request->hasHeader('api-key', $apiKey)
                || $request['sender']['email'] !== 'verified-sender@example.test'
                || $request['to'][0]['email'] !== $user->email
                || ! str_contains($request['textContent'], 'Verify Email Address')
                || ! preg_match('/href="([^"]+)"/', $request['htmlContent'], $link)
            ) {
                return false;
            }

            $verificationUrl = html_entity_decode($link[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $verificationRequest = Request::create($verificationUrl);

            return str_contains($verificationUrl, '/email/verify/'.$user->id.'/'.sha1($user->email))
                && URL::hasValidSignature($verificationRequest);
        });

        $this->assertDatabaseMissing('audit_logs', ['action' => $apiKey]);
    }

    public function test_brevo_delivery_failure_is_reported_without_falling_back_to_mail(): void
    {
        app(IntegrationCredentialService::class)->saveBrevoEmailSettings(
            'xkeysib-test-brevo-failure-api-key-123456',
            'verified-sender@example.test',
            'Pikit',
        );
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['message' => 'rejected'], 401),
        ]);
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'verify-failure@example.test',
            'email_verified_at' => null,
        ]);

        try {
            $user->sendEmailVerificationNotification();
            $this->fail('A failed Brevo delivery must be reported.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Brevo rejected the verification email request (HTTP 401).', $exception->getMessage());
        }

        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.brevo.com/v3/smtp/email');
        Mail::assertNothingOutgoing();
    }

    public function test_google_sign_in_is_not_ready_until_a_web_client_id_is_configured(): void
    {
        $admin = $this->createAdmin();
        config([
            'services.google.client_id_web' => null,
            'services.google.client_id_android' => 'pikit-android-client-id.apps.googleusercontent.com',
            'services.google.client_id_ios' => null,
        ]);
        Http::fake();

        $this->actingAs($admin)
            ->getJson('/admin/api/sections/integrations')
            ->assertOk()
            ->assertJsonPath('integrations.2.status', 'not_configured')
            ->assertJsonPath('integrations.2.testable', true)
            ->assertJsonPath('integrations.2.details', 'Web client: missing · Android: configured · iOS: missing. A Web client ID is required for native sign-in.');

        $this->postJson('/admin/api/integrations/google-signin/test')
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertSee('Save or configure a Google Web OAuth client ID before testing sign-in.');

        Http::assertNothingSent();
    }

    public function test_admin_can_read_saved_integration_credentials_without_caching_them(): void
    {
        $admin = $this->createAdmin();
        $routesKey = 'AIzaSyD-AdminRoutesCredential000000';
        $browserKey = 'AIzaSyD-AdminBrowserCredential000000';
        $paystackPublicKey = 'pk_test_admin_public_credential_123';
        $paystackSecretKey = 'sk_test_admin_secret_credential_123456';

        $credentials = app(IntegrationCredentialService::class);
        $credentials->saveGoogleMapsRoutesKey($routesKey);
        $credentials->saveGoogleMapsBrowserKey($browserKey);
        $credentials->savePaystackKeys($paystackPublicKey, $paystackSecretKey);

        config([
            'services.google_maps.routes_api_key' => 'AIzaSyD-EnvironmentRoutesCredential',
            'services.google.client_id_web' => 'pikit-environment-web.apps.googleusercontent.com',
            'services.google.client_id_android' => 'pikit-environment-android.apps.googleusercontent.com',
            'services.google.client_id_ios' => 'pikit-environment-ios.apps.googleusercontent.com',
            'paystack.public_key' => 'pk_test_environment_public_credential',
            'paystack.secret_key' => 'sk_test_environment_secret_credential',
        ]);

        $this->actingAs($admin)
            ->getJson('/admin/api/integrations/credentials')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertHeader('Pragma', 'no-cache')
            ->assertJsonPath('credentials.google-routes.configured', true)
            ->assertJsonPath('credentials.google-routes.api_key_masked', '••••0000')
            ->assertJsonMissingPath('credentials.google-routes.api_key')
            ->assertJsonPath('credentials.google-maps-browser.api_key', $browserKey)
            ->assertJsonPath('credentials.paystack.public_key', $paystackPublicKey)
            ->assertJsonPath('credentials.paystack.secret_key_configured', true)
            ->assertJsonPath('credentials.paystack.secret_key_masked', '••••3456')
            ->assertJsonMissingPath('credentials.paystack.secret_key')
            ->assertJsonPath('credentials.google-signin.client_id_web', 'pikit-environment-web.apps.googleusercontent.com')
            ->assertJsonPath('credentials.google-signin.client_id_android', 'pikit-environment-android.apps.googleusercontent.com')
            ->assertJsonPath('credentials.google-signin.client_id_ios', 'pikit-environment-ios.apps.googleusercontent.com')
            ->assertDontSee($routesKey)
            ->assertDontSee($paystackSecretKey)
            ->assertDontSee('AIzaSyD-EnvironmentRoutesCredential')
            ->assertDontSee('pk_test_environment_public_credential')
            ->assertDontSee('sk_test_environment_secret_credential');
    }

    public function test_paystack_public_key_can_be_updated_without_resending_saved_secret_key(): void
    {
        $admin = $this->createAdmin();
        $initialPublicKey = 'pk_test_initial_public_key_123456';
        $initialSecretKey = 'sk_test_initial_secret_key_987654';
        $updatedPublicKey = 'pk_test_updated_public_key_555666';

        // Without any stored secret key, secret_key is required.
        $this->actingAs($admin)
            ->withSession($this->adminActionStepUp($admin, 'paystack.keys'))
            ->postJson('/admin/api/actions/paystack.keys', [
                'public_key' => $initialPublicKey,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('secret_key');

        // Store both keys first.
        app(IntegrationCredentialService::class)->savePaystackKeys($initialPublicKey, $initialSecretKey);

        // Now updating public_key alone succeeds and preserves secret_key.
        $this->actingAs($admin)
            ->withSession($this->adminActionStepUp($admin, 'paystack.keys'))
            ->postJson('/admin/api/actions/paystack.keys', [
                'public_key' => $updatedPublicKey,
            ])
            ->assertOk()
            ->assertJsonPath('data.configured', true);

        $credentials = app(IntegrationCredentialService::class);
        $this->assertSame($updatedPublicKey, $credentials->paystackPublicKey());
        $this->assertSame($initialSecretKey, $credentials->paystackSecretKey());
    }

    public function test_google_sign_in_client_ids_are_encrypted_and_only_web_id_is_publicly_returned(): void
    {
        $admin = $this->createAdmin();
        $clientIds = [
            'client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com',
            'client_id_android' => 'pikit-android-client-id.apps.googleusercontent.com',
            'client_id_ios' => 'pikit-ios-client-id.apps.googleusercontent.com',
        ];
        config([
            'services.google.client_id_web' => 'pikit-env-web.apps.googleusercontent.com',
            'services.google.client_id_android' => 'pikit-env-android.apps.googleusercontent.com',
            'services.google.client_id_ios' => 'pikit-env-ios.apps.googleusercontent.com',
        ]);

        $this->actingAs($admin)
            ->withSession($this->adminActionStepUp($admin, 'google-signin.client-ids'))
            ->postJson('/admin/api/actions/google-signin.client-ids', $clientIds)
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertDontSee($clientIds['client_id_web'])
            ->assertDontSee($clientIds['client_id_android'])
            ->assertDontSee($clientIds['client_id_ios']);

        $settings = [
            'client_id_web' => 'google_signin_web_client_id',
            'client_id_android' => 'google_signin_android_client_id',
            'client_id_ios' => 'google_signin_ios_client_id',
        ];
        foreach ($settings as $field => $settingKey) {
            $encryptedValue = Setting::get($settingKey);
            $this->assertIsString($encryptedValue);
            $this->assertNotSame($clientIds[$field], $encryptedValue);
            $this->assertSame($clientIds[$field], Crypt::decryptString($encryptedValue));
        }

        $this->getJson('/admin/api/sections/integrations')
            ->assertOk()
            ->assertJsonPath('integrations.2.status', 'configured');

        $this->getJson('/api/v1/google-auth-config')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('web_client_id', $clientIds['client_id_web'])
            ->assertDontSee($clientIds['client_id_android'])
            ->assertDontSee($clientIds['client_id_ios']);

        $this->getJson('/admin/api/integrations/credentials')
            ->assertOk()
            ->assertJsonPath('credentials.google-signin.client_id_web', $clientIds['client_id_web'])
            ->assertJsonPath('credentials.google-signin.client_id_android', $clientIds['client_id_android'])
            ->assertJsonPath('credentials.google-signin.client_id_ios', $clientIds['client_id_ios']);

        $auditLog = AuditLog::query()->where('action', 'google_signin.client_ids_updated')->firstOrFail();
        $auditJson = json_encode($auditLog->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($clientIds['client_id_web'], $auditJson);
        $this->assertStringNotContainsString($clientIds['client_id_android'], $auditJson);
        $this->assertStringNotContainsString($clientIds['client_id_ios'], $auditJson);
    }

    public function test_google_sign_in_client_ids_require_a_valid_web_id_and_an_administrator(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->withSession($this->adminActionStepUp($admin, 'google-signin.client-ids'))
            ->postJson('/admin/api/actions/google-signin.client-ids', [
                'client_id_web' => 'short',
                'client_id_android' => '',
                'client_id_ios' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('client_id_web');

        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($customer)
            ->postJson('/admin/api/actions/google-signin.client-ids', [
                'client_id_web' => 'pikit-web-client-id.apps.googleusercontent.com',
                'client_id_android' => '',
                'client_id_ios' => '',
            ])
            ->assertForbidden();
    }

    public function test_browser_maps_key_is_encrypted_and_only_exposed_by_public_runtime_config(): void
    {
        $admin = $this->createAdmin();
        $apiKey = 'AIzaSyD-ExampleRestrictedBrowserKey12345';

        $this->actingAs($admin)
            ->withSession($this->adminActionStepUp($admin, 'google-maps.browser-key'))
            ->postJson('/admin/api/actions/google-maps.browser-key', ['api_key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertDontSee($apiKey);

        $encryptedKey = Setting::get('google_maps_browser_api_key');
        $this->assertIsString($encryptedKey);
        $this->assertNotSame($apiKey, $encryptedKey);
        $this->assertSame($apiKey, Crypt::decryptString($encryptedKey));

        $this->getJson('/admin/api/sections/integrations')
            ->assertOk()
            ->assertJsonPath('integrations.5.status', 'configured')
            ->assertDontSee($apiKey)
            ->assertDontSee($encryptedKey);

        $this->getJson('/api/v1/maps-config')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('api_key', $apiKey);

        $auditLog = AuditLog::query()->where('action', 'google_maps.browser_key_updated')->firstOrFail();
        $this->assertStringNotContainsString($apiKey, json_encode($auditLog->toArray(), JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($encryptedKey, json_encode($auditLog->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_browser_maps_key_requires_a_valid_key_and_an_administrator(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin)
            ->withSession($this->adminActionStepUp($admin, 'google-maps.browser-key'))
            ->postJson('/admin/api/actions/google-maps.browser-key', ['api_key' => 'too-short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('api_key');

        $this->withSession($this->adminActionStepUp($admin, 'google-maps.browser-key'))
            ->postJson('/admin/api/actions/google-maps.browser-key', [
                'api_key' => ' '.str_repeat('a', 19),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('api_key');

        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($customer)
            ->postJson('/admin/api/actions/google-maps.browser-key', [
                'api_key' => 'AIzaSyD-ExampleRestrictedBrowserKey12345',
            ])
            ->assertForbidden();
    }

    public function test_routes_and_paystack_credentials_are_encrypted_used_and_not_exposed(): void
    {
        $admin = $this->createAdmin();
        $this->actingAs($admin);
        Depot::factory()->create();

        $routesKey = 'AIzaSyD-AdminRoutesCredential000000';
        $paystackPublicKey = 'pk_test_admin_public_credential_123';
        $paystackSecretKey = 'sk_test_admin_secret_credential_123456';
        config([
            'services.google_maps.routes_api_key' => 'AIzaSyD-EnvironmentRoutesCredential',
            'paystack.public_key' => 'pk_test_environment_public_credential',
            'paystack.secret_key' => 'sk_test_environment_secret_credential',
        ]);
        Http::fake([
            '*routes.googleapis.com/*' => Http::response([
                'routes' => [['distanceMeters' => 2500]],
            ]),
            '*api.paystack.co/balance' => Http::response(['status' => true, 'data' => []]),
        ]);

        $this->withSession($this->adminActionStepUp($admin, 'google-maps.routes-key'))
            ->postJson('/admin/api/actions/google-maps.routes-key', ['api_key' => $routesKey])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertDontSee($routesKey);
        $this->withSession($this->adminActionStepUp($admin, 'paystack.keys'))
            ->postJson('/admin/api/actions/paystack.keys', [
                'public_key' => $paystackPublicKey,
                'secret_key' => $paystackSecretKey,
            ])
            ->assertOk()
            ->assertJsonPath('data.configured', true)
            ->assertDontSee($paystackPublicKey)
            ->assertDontSee($paystackSecretKey);

        $this->postJson('/admin/api/integrations/google-routes/test')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertDontSee($routesKey);
        $this->postJson('/admin/api/integrations/paystack/test')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertDontSee($paystackSecretKey);

        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('X-Goog-Api-Key', $routesKey));
        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Bearer '.$paystackSecretKey));

        foreach ([
            'google_maps_routes_api_key' => $routesKey,
            'paystack_public_api_key' => $paystackPublicKey,
            'paystack_secret_api_key' => $paystackSecretKey,
        ] as $settingKey => $plainTextKey) {
            $encryptedKey = Setting::get($settingKey);
            $this->assertIsString($encryptedKey);
            $this->assertNotSame($plainTextKey, $encryptedKey);
            $this->assertSame($plainTextKey, Crypt::decryptString($encryptedKey));
        }

        $this->getJson('/admin/api/sections/integrations')
            ->assertOk()
            ->assertJsonPath('integrations.0.status', 'configured')
            ->assertJsonPath('integrations.1.status', 'configured')
            ->assertDontSee($routesKey)
            ->assertDontSee($paystackPublicKey)
            ->assertDontSee($paystackSecretKey);

        $this->getJson('/api/v1/maps-config')
            ->assertOk()
            ->assertDontSee($routesKey)
            ->assertDontSee($paystackPublicKey)
            ->assertDontSee($paystackSecretKey);

        $auditValues = json_encode(
            AuditLog::query()
                ->whereIn('action', ['google_maps.routes_key_updated', 'paystack.credentials_updated'])
                ->get()
                ->toArray(),
            JSON_THROW_ON_ERROR,
        );
        $this->assertStringNotContainsString($routesKey, $auditValues);
        $this->assertStringNotContainsString($paystackPublicKey, $auditValues);
        $this->assertStringNotContainsString($paystackSecretKey, $auditValues);
    }

    public function test_google_routes_connection_test_uses_server_credentials_and_returns_only_safe_status(): void
    {
        $admin = $this->createAdmin();
        Depot::factory()->create();
        config([
            'services.google_maps.routes_api_key' => 'google-routes-secret',
            'services.google_maps.routes_url' => 'https://routes.googleapis.com/directions/v2:computeRoutes',
        ]);
        Http::fake([
            '*routes.googleapis.com/*' => Http::response([
                'routes' => [['distanceMeters' => 2500]],
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/integrations/google-routes/test')
            ->assertOk()
            ->assertJsonPath('provider', 'google-routes')
            ->assertJsonPath('success', true)
            ->assertDontSee('google-routes-secret');

        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('X-Goog-Api-Key', 'google-routes-secret')
            && $request->url() === 'https://routes.googleapis.com/directions/v2:computeRoutes');
    }

    public function test_paystack_connection_test_does_not_return_balance_or_credentials(): void
    {
        $admin = $this->createAdmin();
        config([
            'paystack.secret_key' => 'paystack-secret',
            'paystack.payment_url' => 'https://api.paystack.co',
        ]);
        Http::fake([
            '*api.paystack.co/balance' => Http::response([
                'status' => true,
                'data' => [['balance' => 25000000]],
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/integrations/paystack/test')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data')
            ->assertDontSee('25000000')
            ->assertDontSee('paystack-secret');

        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Bearer paystack-secret')
            && $request->url() === 'https://api.paystack.co/balance');
    }

    public function test_google_sign_in_connection_test_only_checks_openid_endpoint_reachability(): void
    {
        $admin = $this->createAdmin();
        config([
            'services.google.client_id_web' => 'google-web-client-id',
            'services.google.client_id_android' => null,
            'services.google.client_id_ios' => null,
        ]);
        Http::fake([
            '*accounts.google.com/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://accounts.google.com',
            ]),
        ]);

        $this->actingAs($admin)
            ->postJson('/admin/api/integrations/google-signin/test')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('client_ids')
            ->assertDontSee('google-web-client-id')
            ->assertSee('Google client token audience is still verified during sign-in.');
    }

    public function test_only_an_administrator_can_run_integration_tests(): void
    {
        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($customer)
            ->postJson('/admin/api/integrations/google-signin/test')
            ->assertForbidden();

        $this->getJson('/admin/api/integrations/credentials')
            ->assertForbidden();
    }

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
    }

    private function adminActionStepUp(User $admin, string $action): array
    {
        return [
            'admin.totp.step_up' => [
                'admin_id' => $admin->id,
                'purpose' => 'admin-action:'.$action,
                'expires_at' => now()->addMinute()->timestamp,
            ],
        ];
    }
}

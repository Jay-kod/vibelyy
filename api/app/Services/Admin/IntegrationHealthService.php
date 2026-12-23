<?php

namespace App\Services\Admin;

use App\Exceptions\RouteCalculationException;
use App\Models\Depot;
use App\Services\BrevoEmailService;
use App\Services\FirebaseConfiguration;
use App\Services\IntegrationCredentialService;
use App\Services\Pricing\GoogleMapsRoutesProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class IntegrationHealthService
{
    /**
     * @return array{title: string, categories: list<array{id: string, name: string, description: string, icon: string}>, integrations: list<array<string, mixed>>}
     */
    public function adminOverview(): array
    {
        $credentials = app(IntegrationCredentialService::class);
        $googleMapsRoutesKeyConfigured = $this->configured($credentials->googleMapsRoutesKey());
        $googleMapsBrowserKeyConfigured = $this->configured($credentials->googleMapsBrowserKey());
        $googleClientIds = $credentials->googleClientIds();
        $googleWebClientConfigured = $this->configured($googleClientIds['web']);
        $paystackSecretConfigured = $this->configured($credentials->paystackSecretKey());
        $paystackPublicConfigured = $this->configured($credentials->paystackPublicKey());
        $firebaseConfigured = $this->firebaseCredentialsConfigured();

        return [
            'title' => 'API integrations',
            'categories' => [
                [
                    'id' => 'maps',
                    'name' => 'Maps & location',
                    'description' => 'Maps, address search, and delivery routes.',
                    'icon' => '⌖',
                ],
                [
                    'id' => 'payments',
                    'name' => 'Payments',
                    'description' => 'Customer payments and payment verification.',
                    'icon' => '₦',
                ],
                [
                    'id' => 'identity',
                    'name' => 'Identity & sign-in',
                    'description' => 'Authentication and account identity providers.',
                    'icon' => '♙',
                ],
                [
                    'id' => 'messaging',
                    'name' => 'Messaging',
                    'description' => 'Push, SMS, and WhatsApp delivery updates.',
                    'icon' => '⌁',
                ],
                [
                    'id' => 'email',
                    'name' => 'Email delivery',
                    'description' => 'Verification emails for customer and rider accounts.',
                    'icon' => '✉',
                ],
            ],
            'integrations' => [
                [
                    'id' => 'google-routes',
                    'category' => 'maps',
                    'name' => 'Google Maps Routes',
                    'description' => 'Server-side driving routes for delivery distance quotes.',
                    'status' => $googleMapsRoutesKeyConfigured
                        ? 'configured'
                        : 'not_configured',
                    'details' => $googleMapsRoutesKeyConfigured
                        ? 'Server API key is configured.'
                        : 'Save a server-restricted Routes API key below.',
                    'testable' => $googleMapsRoutesKeyConfigured,
                ],
                [
                    'id' => 'paystack',
                    'category' => 'payments',
                    'name' => 'Paystack',
                    'description' => 'Payment initialization and signed payment webhooks.',
                    'status' => $paystackSecretConfigured && $paystackPublicConfigured
                        ? 'configured'
                        : 'not_configured',
                    'details' => sprintf(
                        'Public key: %s · Secret key: %s',
                        $paystackPublicConfigured ? 'configured' : 'missing',
                        $paystackSecretConfigured ? 'configured' : 'missing',
                    ),
                    'testable' => $paystackSecretConfigured && $paystackPublicConfigured,
                ],
                [
                    'id' => 'google-signin',
                    'category' => 'identity',
                    'name' => 'Google Sign-In',
                    'description' => 'Google ID-token verification for web, Android, and iOS clients.',
                    'status' => $googleWebClientConfigured ? 'configured' : 'not_configured',
                    'details' => sprintf(
                        'Web client: %s · Android: %s · iOS: %s. A Web client ID is required for native sign-in.',
                        $this->configured($googleClientIds['web']) ? 'configured' : 'missing',
                        $this->configured($googleClientIds['android']) ? 'configured' : 'missing',
                        $this->configured($googleClientIds['ios']) ? 'configured' : 'missing',
                    ),
                    'testable' => true,
                ],
                [
                    'id' => 'fcm',
                    'category' => 'messaging',
                    'name' => 'Firebase Cloud Messaging',
                    'description' => 'Queued push delivery for registered Android devices.',
                    'status' => $firebaseConfigured ? 'configured' : 'not_configured',
                    'details' => $firebaseConfigured
                        ? 'Server service-account credentials are available.'
                        : 'Server service-account credentials are not configured.',
                    'testable' => false,
                ],
                [
                    'id' => 'sms-whatsapp',
                    'category' => 'messaging',
                    'name' => 'SMS / WhatsApp',
                    'description' => 'Fallback messaging for delivery milestones.',
                    'status' => 'not_configured',
                    'details' => 'No SMS or WhatsApp provider is configured.',
                    'testable' => false,
                ],
                [
                    'id' => 'google-maps-browser',
                    'category' => 'maps',
                    'name' => 'Google Maps for the app',
                    'description' => 'Browser key for the app map and Places address search.',
                    'status' => $googleMapsBrowserKeyConfigured ? 'configured' : 'not_configured',
                    'details' => $googleMapsBrowserKeyConfigured
                        ? 'Browser API key is stored encrypted.'
                        : 'Save a restricted browser key below. Do not use the server Routes key.',
                    'testable' => $googleMapsBrowserKeyConfigured,
                ],
                [
                    'id' => 'brevo-email',
                    'category' => 'email',
                    'name' => 'Brevo transactional email',
                    'description' => 'Signed email-verification links for customer and rider accounts.',
                    'status' => $credentials->brevoEmailConfigured()
                        ? 'configured'
                        : 'not_configured',
                    'details' => $credentials->brevoEmailConfigured()
                        ? 'Brevo is configured. Manage delivery settings on the Email API page.'
                        : 'Set up email delivery on the Email API page.',
                    'testable' => false,
                ],
            ],
        ];
    }

    /**
     * @return array{title: string, description: string, status: string, testable: bool}
     */
    public function emailApiOverview(): array
    {
        $configured = app(IntegrationCredentialService::class)->brevoEmailConfigured();

        return [
            'title' => 'Email API',
            'description' => 'Configure Brevo for customer and rider email-verification messages.',
            'status' => $configured ? 'configured' : 'not_configured',
            'testable' => $configured,
        ];
    }

    /**
     * @return array{success: bool, message: string, tested_at: string}
     */
    public function test(string $provider): array
    {
        return match ($provider) {
            'google-routes' => $this->testGoogleRoutes(),
            'paystack' => $this->testPaystack(),
            'google-signin' => $this->testGoogleSignIn(),
            'brevo-email' => $this->testBrevoEmail(),
            default => throw new NotFoundHttpException,
        };
    }

    private function testBrevoEmail(): array
    {
        $result = app(BrevoEmailService::class)->testConnection();

        return $this->result($result['success'], $result['message']);
    }

    private function firebaseCredentialsConfigured(): bool
    {
        return app(FirebaseConfiguration::class)->credentialsPath() !== null;
    }

    private function testGoogleRoutes(): array
    {
        if (! $this->configured(app(IntegrationCredentialService::class)->googleMapsRoutesKey())) {
            return $this->result(false, 'Save or configure the Google Maps Routes API key before testing.');
        }

        $depot = Depot::query()
            ->where('is_active', true)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->orderBy('id')
            ->first(['lat', 'lng']);

        if (! $depot) {
            return $this->result(false, 'Add an active depot with verified coordinates before testing Google Routes.');
        }

        $originLat = (float) $depot->lat;
        $originLng = (float) $depot->lng;
        $destinationLat = $originLat < 89.999 ? $originLat + 0.001 : $originLat - 0.001;
        $destinationLng = $originLng < 179.999 ? $originLng + 0.001 : $originLng - 0.001;

        try {
            $distanceKm = app(GoogleMapsRoutesProvider::class)->calculateDistanceKm(
                $originLat,
                $originLng,
                $destinationLat,
                $destinationLng,
            );
        } catch (RouteCalculationException $exception) {
            return $this->result(false, $exception->getMessage());
        }

        return $this->result(true, sprintf('Google Routes responded with a %.2f km sample route.', $distanceKm));
    }

    private function testPaystack(): array
    {
        $secretKey = app(IntegrationCredentialService::class)->paystackSecretKey();

        if (! $this->configured($secretKey)) {
            return $this->result(false, 'Save or configure Paystack API keys before testing.');
        }

        $baseUrl = rtrim((string) config('paystack.payment_url', 'https://api.paystack.co'), '/');

        try {
            $response = Http::withToken($secretKey)
                ->acceptJson()
                ->timeout(8)
                ->get($baseUrl.'/balance');
        } catch (ConnectionException) {
            return $this->result(false, 'Could not reach Paystack. Check server network connectivity.');
        }

        if (! $response->successful() || $response->json('status') !== true) {
            return $this->result(false, 'Paystack rejected the read-only connection check (HTTP '.$response->status().').');
        }

        return $this->result(true, 'Paystack accepted the read-only connection check; balance values were not displayed.');
    }

    private function testGoogleSignIn(): array
    {
        $clientIds = app(IntegrationCredentialService::class)->googleClientIds();

        if (! $this->configured($clientIds['web'])) {
            return $this->result(false, 'Save or configure a Google Web OAuth client ID before testing sign-in.');
        }

        try {
            $response = Http::acceptJson()
                ->timeout(8)
                ->get('https://accounts.google.com/.well-known/openid-configuration');
        } catch (ConnectionException) {
            return $this->result(false, 'Could not reach Google OpenID configuration. Check server network connectivity.');
        }

        if (! $response->successful() || $response->json('issuer') !== 'https://accounts.google.com') {
            return $this->result(false, 'Google OpenID configuration returned an unexpected response.');
        }

        return $this->result(
            true,
            'Google OpenID endpoint is reachable. Google client token audience is still verified during sign-in.',
        );
    }

    private function configured(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private function result(bool $success, string $message): array
    {
        return [
            'success' => $success,
            'message' => $message,
            'tested_at' => now()->toIso8601String(),
        ];
    }
}

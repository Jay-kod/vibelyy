<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;

class IntegrationCredentialService
{
    public const GOOGLE_MAPS_BROWSER_KEY = 'google_maps_browser_api_key';

    public const GOOGLE_MAPS_ROUTES_KEY = 'google_maps_routes_api_key';

    public const GOOGLE_SIGNIN_WEB_CLIENT_ID = 'google_signin_web_client_id';

    public const GOOGLE_SIGNIN_ANDROID_CLIENT_ID = 'google_signin_android_client_id';

    public const GOOGLE_SIGNIN_IOS_CLIENT_ID = 'google_signin_ios_client_id';

    public const PAYSTACK_PUBLIC_KEY = 'paystack_public_api_key';

    public const PAYSTACK_SECRET_KEY = 'paystack_secret_api_key';

    public const BREVO_API_KEY = 'brevo_email_api_key';

    public const BREVO_SENDER_EMAIL = 'brevo_email_sender_email';

    public const BREVO_SENDER_NAME = 'brevo_email_sender_name';

    public function storedCredentials(): array
    {
        $routesKey = $this->readStored(self::GOOGLE_MAPS_ROUTES_KEY);
        $paystackSecret = $this->readStored(self::PAYSTACK_SECRET_KEY);
        $brevoApiKey = $this->brevoApiKey();

        return [
            'google-routes' => [
                'configured' => $routesKey !== null,
                'api_key_masked' => self::maskSecret($routesKey),
            ],
            'google-maps-browser' => ['api_key' => $this->readStored(self::GOOGLE_MAPS_BROWSER_KEY)],
            'google-signin' => [
                'client_id_web' => $this->googleWebClientId(),
                'client_id_android' => $this->googleAndroidClientId(),
                'client_id_ios' => $this->googleIosClientId(),
            ],
            'paystack' => [
                'public_key' => $this->readStored(self::PAYSTACK_PUBLIC_KEY),
                'secret_key_configured' => $paystackSecret !== null,
                'secret_key_masked' => self::maskSecret($paystackSecret),
            ],
            'brevo-email' => [
                'api_key_configured' => $brevoApiKey !== null,
                'api_key_masked' => self::maskSecret($brevoApiKey),
                'sender_email' => $this->brevoSenderEmail(),
                'sender_name' => $this->brevoSenderName(),
            ],
        ];
    }

    public function googleMapsBrowserKey(): ?string
    {
        return $this->read(self::GOOGLE_MAPS_BROWSER_KEY);
    }

    public function googleMapsRoutesKey(): ?string
    {
        return $this->read(self::GOOGLE_MAPS_ROUTES_KEY, config('services.google_maps.routes_api_key'));
    }

    /**
     * @return array{web: ?string, android: ?string, ios: ?string}
     */
    public function googleClientIds(): array
    {
        return [
            'web' => $this->googleWebClientId(),
            'android' => $this->googleAndroidClientId(),
            'ios' => $this->googleIosClientId(),
        ];
    }

    public function googleWebClientId(): ?string
    {
        return $this->read(self::GOOGLE_SIGNIN_WEB_CLIENT_ID, config('services.google.client_id_web'));
    }

    public function googleAndroidClientId(): ?string
    {
        return $this->read(self::GOOGLE_SIGNIN_ANDROID_CLIENT_ID, config('services.google.client_id_android'));
    }

    public function googleIosClientId(): ?string
    {
        return $this->read(self::GOOGLE_SIGNIN_IOS_CLIENT_ID, config('services.google.client_id_ios'));
    }

    public function paystackPublicKey(): ?string
    {
        return $this->read(self::PAYSTACK_PUBLIC_KEY, config('paystack.public_key'));
    }

    public function paystackSecretKey(): ?string
    {
        return $this->read(self::PAYSTACK_SECRET_KEY, config('paystack.secret_key'));
    }

    public function saveGoogleMapsBrowserKey(string $apiKey): void
    {
        $this->save(self::GOOGLE_MAPS_BROWSER_KEY, $apiKey);
    }

    public function saveGoogleMapsRoutesKey(string $apiKey): void
    {
        $this->save(self::GOOGLE_MAPS_ROUTES_KEY, $apiKey);
    }

    public function saveGoogleClientIds(string $web, string $android, string $ios): void
    {
        $this->save(self::GOOGLE_SIGNIN_WEB_CLIENT_ID, $web);
        $this->save(self::GOOGLE_SIGNIN_ANDROID_CLIENT_ID, $android);
        $this->save(self::GOOGLE_SIGNIN_IOS_CLIENT_ID, $ios);
    }

    public function savePaystackKeys(string $publicKey, ?string $secretKey = null): void
    {
        $this->save(self::PAYSTACK_PUBLIC_KEY, $publicKey);
        if ($secretKey !== null) {
            $this->save(self::PAYSTACK_SECRET_KEY, $secretKey);
        }
    }

    public function hasStoredPaystackSecretKey(): bool
    {
        return $this->readStored(self::PAYSTACK_SECRET_KEY) !== null;
    }

    public function brevoApiKey(): ?string
    {
        return $this->readStored(self::BREVO_API_KEY);
    }

    public function brevoSenderEmail(): ?string
    {
        return $this->readStored(self::BREVO_SENDER_EMAIL);
    }

    public function brevoSenderName(): ?string
    {
        return $this->readStored(self::BREVO_SENDER_NAME);
    }

    public function brevoEmailConfigured(): bool
    {
        return $this->brevoApiKey() !== null
            && $this->brevoSenderEmail() !== null
            && $this->brevoSenderName() !== null;
    }

    public function saveBrevoEmailSettings(?string $apiKey, string $senderEmail, string $senderName): void
    {
        if ($apiKey !== null) {
            $this->save(self::BREVO_API_KEY, $apiKey);
        }

        $this->save(self::BREVO_SENDER_EMAIL, $senderEmail);
        $this->save(self::BREVO_SENDER_NAME, $senderName);
    }

    private static function maskSecret(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return '••••'.substr($value, -4);
    }

    private function read(string $settingKey, mixed $fallback = null): ?string
    {
        $storedValue = $this->readStored($settingKey);

        return $storedValue ?? (is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null);
    }

    private function readStored(string $settingKey): ?string
    {
        $encryptedValue = Setting::get($settingKey);

        return is_string($encryptedValue) && $encryptedValue !== ''
            ? Crypt::decryptString($encryptedValue)
            : null;
    }

    private function save(string $settingKey, string $value): void
    {
        Setting::set($settingKey, Crypt::encryptString($value));
    }
}

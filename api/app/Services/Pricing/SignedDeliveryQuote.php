<?php

namespace App\Services\Pricing;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use JsonException;

class SignedDeliveryQuote
{
    private const EXPIRY_MINUTES = 30;

    /**
     * @param  array<string, mixed>  $requestData
     * @param  array<string, mixed>  $quote
     * @return array{quote_token: string, quote_expires_at: string}
     */
    public function issue(array $requestData, array $quote): array
    {
        $expiresAt = now()->addMinutes(self::EXPIRY_MINUTES);
        $payload = json_encode([
            'input' => $this->normalizeInput($requestData),
            'quote' => $quote,
            'expires_at' => $expiresAt->timestamp,
        ], JSON_THROW_ON_ERROR);

        return [
            'quote_token' => Crypt::encryptString($payload),
            'quote_expires_at' => $expiresAt->toISOString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $requestData
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function resolve(string $token, array $requestData): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw ValidationException::withMessages([
                'quote_token' => ['The quote is invalid. Refresh the quote and try again.'],
            ]);
        }

        if (! is_array($payload)
            || ! is_numeric($payload['expires_at'] ?? null)
            || (int) $payload['expires_at'] < now()->timestamp) {
            throw ValidationException::withMessages([
                'quote_token' => ['The quote has expired. Refresh the quote before submitting.'],
            ]);
        }

        if (($payload['input'] ?? null) !== $this->normalizeInput($requestData)) {
            throw ValidationException::withMessages([
                'quote_token' => ['The delivery details changed after this quote. Refresh it before submitting.'],
            ]);
        }

        if (! is_array($payload['quote'] ?? null)) {
            throw ValidationException::withMessages([
                'quote_token' => ['The quote is invalid. Refresh the quote and try again.'],
            ]);
        }

        return $payload['quote'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{depot_id: int, speed_tier_id: int, size_tier_id: int, dropoff_lat: string, dropoff_lng: string}
     */
    private function normalizeInput(array $data): array
    {
        return [
            'depot_id' => (int) $data['depot_id'],
            'speed_tier_id' => (int) $data['speed_tier_id'],
            'size_tier_id' => (int) $data['size_tier_id'],
            'dropoff_lat' => number_format((float) $data['dropoff_lat'], 7, '.', ''),
            'dropoff_lng' => number_format((float) $data['dropoff_lng'], 7, '.', ''),
        ];
    }
}

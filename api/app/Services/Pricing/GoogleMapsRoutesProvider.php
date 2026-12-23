<?php

namespace App\Services\Pricing;

use App\Exceptions\RouteCalculationException;
use App\Services\IntegrationCredentialService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GoogleMapsRoutesProvider
{
    public function calculateDistanceKm(
        float $originLat,
        float $originLng,
        float $destinationLat,
        float $destinationLng
    ): float {
        $apiKey = app(IntegrationCredentialService::class)->googleMapsRoutesKey();

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RouteCalculationException('Route calculation is not configured. Please try again later.');
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'routes.distanceMeters',
                ])
                ->timeout(8)
                ->post(config('services.google_maps.routes_url'), [
                    'origin' => [
                        'location' => [
                            'latLng' => [
                                'latitude' => $originLat,
                                'longitude' => $originLng,
                            ],
                        ],
                    ],
                    'destination' => [
                        'location' => [
                            'latLng' => [
                                'latitude' => $destinationLat,
                                'longitude' => $destinationLng,
                            ],
                        ],
                    ],
                    'travelMode' => 'DRIVE',
                    'routingPreference' => 'TRAFFIC_UNAWARE',
                ]);
        } catch (ConnectionException $exception) {
            throw new RouteCalculationException(
                'Could not calculate a driving route. Check your connection and try again.',
                previous: $exception,
            );
        }

        if (! $response->successful()) {
            throw new RouteCalculationException('Could not calculate a driving route. Please try again.');
        }

        $distanceMeters = $response->json('routes.0.distanceMeters');

        if (! is_numeric($distanceMeters) || (float) $distanceMeters <= 0) {
            throw new RouteCalculationException('No driving route was found for these locations.');
        }

        return round(((float) $distanceMeters) / 1000, 2);
    }
}

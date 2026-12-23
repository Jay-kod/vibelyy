<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\IntegrationCredentialService;
use Illuminate\Http\JsonResponse;

class GoogleMapsConfigController
{
    public function __invoke(IntegrationCredentialService $credentials): JsonResponse
    {
        return response()
            ->json(['api_key' => $credentials->googleMapsBrowserKey()])
            ->header('Cache-Control', 'no-store, private');
    }
}

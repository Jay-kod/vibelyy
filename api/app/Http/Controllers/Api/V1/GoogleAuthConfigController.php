<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\IntegrationCredentialService;
use Illuminate\Http\JsonResponse;

class GoogleAuthConfigController
{
    public function __invoke(IntegrationCredentialService $credentials): JsonResponse
    {
        return response()
            ->json(['web_client_id' => $credentials->googleWebClientId()])
            ->header('Cache-Control', 'no-store, private');
    }
}

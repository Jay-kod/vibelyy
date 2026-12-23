<?php

namespace App\Http\Controllers\Admin;

use App\Services\IntegrationCredentialService;
use Illuminate\Http\JsonResponse;

class AdminIntegrationCredentialsController
{
    public function __invoke(IntegrationCredentialService $credentials): JsonResponse
    {
        return response()
            ->json(['credentials' => $credentials->storedCredentials()])
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache');
    }
}

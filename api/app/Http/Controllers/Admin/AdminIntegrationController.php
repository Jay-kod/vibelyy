<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\IntegrationHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminIntegrationController
{
    public function __invoke(
        Request $request,
        string $provider,
        IntegrationHealthService $integrations,
    ): JsonResponse {
        return response()->json([
            'provider' => $provider,
            ...$integrations->test($provider),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Installation\ReportAppInstallationRequest;
use App\Services\AppInstallationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class AppInstallationController extends Controller
{
    public function store(
        ReportAppInstallationRequest $request,
        AppInstallationService $installations,
    ): JsonResponse {
        $validated = $request->validated();

        $installations->report(
            $validated['installation_id'],
            $validated['platform'],
            $validated['app_version'],
        );

        return response()->json([
            'message' => 'Installation report received.',
        ], Response::HTTP_OK);
    }
}

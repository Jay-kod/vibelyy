<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Device\RegisterDeviceTokenRequest;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DeviceTokenController extends Controller
{
    /**
     * Register or update a push device token for the authenticated user.
     */
    public function store(RegisterDeviceTokenRequest $request): JsonResponse
    {
        $deviceToken = DeviceToken::updateOrCreate(
            ['token' => $request->validated('token')],
            [
                'user_id' => $request->user()->id,
                'platform' => $request->validated('platform'),
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'message' => 'Device token registered successfully.',
            'device_token' => [
                'id' => $deviceToken->id,
                'platform' => $deviceToken->platform,
                'last_used_at' => $deviceToken->last_used_at?->toISOString(),
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * Remove a push device token (e.g. on logout).
     */
    public function destroy(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
        ]);

        DeviceToken::where('user_id', $request->user()->id)
            ->where('token', $request->input('token'))
            ->delete();

        return response()->json([
            'message' => 'Device token removed successfully.',
        ], Response::HTTP_OK);
    }
}

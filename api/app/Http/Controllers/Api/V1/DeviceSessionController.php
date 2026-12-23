<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class DeviceSessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $currentToken = $request->user()->currentAccessToken();
        $currentId = $currentToken instanceof PersonalAccessToken ? $currentToken->getKey() : null;

        return response()->json([
            'devices' => $request->user()->tokens()
                ->latest('last_used_at')
                ->get(['id', 'name', 'created_at', 'last_used_at'])
                ->map(fn (PersonalAccessToken $token): array => [
                    'id' => $token->id,
                    'name' => $token->name,
                    'created_at' => $token->created_at?->toISOString(),
                    'last_used_at' => $token->last_used_at?->toISOString(),
                    'is_current' => $token->id === $currentId,
                ])
                ->values(),
        ]);
    }

    public function destroy(Request $request, int $token): JsonResponse
    {
        $deviceToken = $request->user()->tokens()->whereKey($token)->firstOrFail();
        $deviceToken->delete();

        return response()->json([
            'message' => 'Device session revoked.',
            'current_session_revoked' => $deviceToken->id === $request->user()->currentAccessToken()?->getKey(),
        ], Response::HTTP_OK);
    }
}

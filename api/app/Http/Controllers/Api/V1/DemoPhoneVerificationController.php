<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Customers\SimulatePhoneVerification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SimulatePhoneVerificationRequest;
use App\Http\Requests\Account\VerifyDemoPhoneRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\PrototypeVerificationSimulation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DemoPhoneVerificationController extends Controller
{
    private const DEMO_CODE = '123456';

    public function sendCode(
        Request $request,
        PrototypeVerificationSimulation $verificationSimulation
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User && $verificationSimulation->allows($user), 404);
        abort_if(blank($user->phone), 422, 'Add a phone number before requesting verification.');

        return response()->json([
            'message' => 'Prototype demo only. No SMS was sent.',
            'demo_code' => self::DEMO_CODE,
            'demo_only' => true,
        ]);
    }

    public function verify(
        VerifyDemoPhoneRequest $request,
        PrototypeVerificationSimulation $verificationSimulation
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User && $verificationSimulation->allows($user), 404);

        if (! hash_equals(self::DEMO_CODE, $request->validated('code'))) {
            return response()->json(['message' => 'The demo verification code is incorrect.'], 422);
        }

        abort_if(blank($user->phone), 422, 'Add a phone number before verifying it.');
        $user->forceFill(['phone_verified_at' => now()])->save();

        return response()->json([
            'message' => 'Phone verified in prototype demo mode.',
            'user' => new UserResource($user->fresh()),
            'demo_only' => true,
        ]);
    }

    public function simulate(
        SimulatePhoneVerificationRequest $request,
        SimulatePhoneVerification $action
    ): JsonResponse {
        $user = $action->execute(
            $request->user(),
            $request->validated('phone')
        );

        return response()->json([
            'message' => 'Phone and profile verified in prototype simulation mode.',
            'user' => new UserResource($user),
            'demo_only' => true,
        ]);
    }
}

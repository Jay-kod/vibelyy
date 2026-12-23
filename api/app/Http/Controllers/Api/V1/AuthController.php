<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AuthenticateCustomerWithPassword;
use App\Actions\Auth\AuthenticateTestCustomer;
use App\Actions\Auth\AuthenticateWithGoogle;
use App\Actions\Auth\RegisterCustomerWithEmail;
use App\Actions\Auth\RequestCustomerPasswordReset;
use App\Actions\Auth\ResendCustomerEmailVerification;
use App\Actions\Auth\ResetCustomerPassword;
use App\Actions\Auth\SimulateCustomerEmailVerification;
use App\Actions\Auth\VerifyCustomerEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\EmailAddressRequest;
use App\Http\Requests\Auth\EmailPasswordLoginRequest;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Requests\Auth\RegisterCustomerRequest;
use App\Http\Requests\Auth\ResetCustomerPasswordRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    /**
     * Exchange a Google ID token for a Sanctum access token.
     */
    public function google(GoogleLoginRequest $request, AuthenticateWithGoogle $action): JsonResponse
    {
        $result = $action->execute(
            idToken: $request->validated('id_token'),
            deviceName: $request->validated('device_name', 'mobile')
        );

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'is_profile_complete' => $result['is_profile_complete'],
        ], Response::HTTP_OK);
    }

    /**
     * Authenticate the seeded customer account in local development.
     */
    public function testCustomer(AuthenticateTestCustomer $action): JsonResponse
    {
        $result = $action->execute();

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'is_profile_complete' => $result['is_profile_complete'],
        ], Response::HTTP_OK);
    }

    public function register(
        RegisterCustomerRequest $request,
        RegisterCustomerWithEmail $action
    ): JsonResponse {
        $user = $action->execute($request->validated());

        return response()->json([
            'message' => 'Your account was created. Check your email for a verification link before signing in.',
        ], Response::HTTP_CREATED);
    }

    public function emailLogin(
        EmailPasswordLoginRequest $request,
        AuthenticateCustomerWithPassword $action
    ): JsonResponse {
        $result = $action->execute(
            email: $request->validated('email'),
            password: $request->validated('password'),
            deviceName: $request->validated('device_name', 'web')
        );

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'is_profile_complete' => $result['is_profile_complete'],
        ], Response::HTTP_OK);
    }

    public function resendEmailVerification(
        EmailAddressRequest $request,
        ResendCustomerEmailVerification $action
    ): JsonResponse {
        $action->execute($request->validated('email'));

        return response()->json([
            'message' => 'If an unverified customer account exists for that email, a verification link has been sent.',
        ], Response::HTTP_OK);
    }

    public function simulateEmailVerification(
        EmailPasswordLoginRequest $request,
        SimulateCustomerEmailVerification $action
    ): JsonResponse {
        $result = $action->execute(
            email: $request->validated('email'),
            password: $request->validated('password'),
            deviceName: $request->validated('device_name', 'web')
        );

        return response()->json([
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'is_profile_complete' => $result['is_profile_complete'],
        ], Response::HTTP_OK);
    }

    public function verifyEmail(
        int $id,
        string $hash,
        VerifyCustomerEmail $action
    ): RedirectResponse {
        $action->execute($id, $hash);

        return redirect()->away(rtrim(config('app.frontend_url'), '/').'/login?verified=1');
    }

    public function requestPasswordReset(
        EmailAddressRequest $request,
        RequestCustomerPasswordReset $action
    ): JsonResponse {
        $action->execute($request->validated('email'));

        return response()->json([
            'message' => 'If a customer account exists for that email, a password reset link has been sent.',
        ], Response::HTTP_OK);
    }

    public function resetPassword(
        ResetCustomerPasswordRequest $request,
        ResetCustomerPassword $action
    ): JsonResponse {
        $action->execute($request->validated());

        return response()->json([
            'message' => 'Your password has been reset. You can now sign in.',
        ], Response::HTTP_OK);
    }

    /**
     * Log out and revoke current Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ], Response::HTTP_OK);
    }
}

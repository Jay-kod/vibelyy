<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ChangeCustomerEmail;
use App\Actions\Auth\ReverifyCustomerEmail;
use App\Actions\Customers\DeactivateCustomerAccount;
use App\Actions\Customers\SetEmailContactConsent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateEmailContactConsentRequest;
use App\Http\Requests\Account\UpdateNotificationPreferencesRequest;
use App\Http\Requests\Auth\GoogleIdentityRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    /**
     * Get the authenticated user's profile.
     */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function reverifyEmail(
        GoogleIdentityRequest $request,
        ReverifyCustomerEmail $action
    ): JsonResponse {
        $user = $action->execute($request->user(), $request->validated('id_token'));

        return response()->json([
            'user' => new UserResource($user),
            'message' => 'Your current Google email has been verified again.',
        ], Response::HTTP_OK);
    }

    public function changeEmail(
        GoogleIdentityRequest $request,
        ChangeCustomerEmail $action
    ): JsonResponse {
        $user = $action->execute($request->user(), $request->validated('id_token'));

        return response()->json([
            'user' => new UserResource($user),
            'message' => 'Your sign-in email has been changed.',
        ], Response::HTTP_OK);
    }

    public function updateEmailContactConsent(
        UpdateEmailContactConsentRequest $request,
        SetEmailContactConsent $action
    ): JsonResponse {
        $consented = $request->validated('consented');
        $user = $action->execute($request->user(), filter_var($consented, FILTER_VALIDATE_BOOLEAN));

        return response()->json([
            'user' => new UserResource($user),
            'message' => $user->email_contact_consented
                ? 'Your email contact consent has been saved.'
                : 'Your email contact consent has been withdrawn.',
        ], Response::HTTP_OK);
    }

    /**
     * Update profile details (phone number) and mark profile as completed.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validated();
        if ($user->profile_completed_at === null) {
            $data['profile_completed_at'] = now();
        }
        $phoneChanged = array_key_exists('phone', $data) && $data['phone'] !== $user->phone;

        $user->fill($data);
        if ($phoneChanged) {
            $user->forceFill(['phone_verified_at' => null]);
        }
        $user->save();

        return response()->json([
            'user' => new UserResource($user->fresh()),
            'message' => 'Profile updated successfully.',
        ], Response::HTTP_OK);
    }

    public function updatePreferences(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        $preferences = array_merge(
            ['delivery_updates' => true],
            $request->user()->notification_preferences ?? [],
            $request->validated(),
        );

        $request->user()->forceFill(['notification_preferences' => $preferences])->save();

        return response()->json([
            'notification_preferences' => $request->user()->fresh()->notification_preferences,
            'message' => 'Notification preferences updated.',
        ]);
    }

    public function deactivate(Request $request, DeactivateCustomerAccount $action): JsonResponse
    {
        $action->execute($request->user());

        return response()->json([
            'message' => 'Your account has been deactivated. Your records remain available to administrators.',
        ], Response::HTTP_OK);
    }
}

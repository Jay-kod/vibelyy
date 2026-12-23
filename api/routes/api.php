<?php

use App\Http\Controllers\Api\V1\AppContentController;
use App\Http\Controllers\Api\V1\AppInstallationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AvatarController;
use App\Http\Controllers\Api\V1\AvatarUploadController;
use App\Http\Controllers\Api\V1\DemoPhoneVerificationController;
use App\Http\Controllers\Api\V1\DeviceSessionController;
use App\Http\Controllers\Api\V1\DeviceTokenController;
use App\Http\Controllers\Api\V1\GoogleAuthConfigController;
use App\Http\Controllers\Api\V1\GoogleMapsConfigController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\JobDraftController;
use App\Http\Controllers\Api\V1\JobPhotoController;
use App\Http\Controllers\Api\V1\KycSubmissionController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaystackWebhookController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReferenceDataController;
use App\Http\Controllers\Api\V1\RefundDetailsController;
use App\Http\Controllers\Api\V1\RiderApplicationController;
use App\Http\Controllers\Api\V1\RiderJobController;
use App\Http\Controllers\Api\V1\SavedPlaceController;
use App\Http\Controllers\AppContentAssetController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureApprovedCustomerKyc;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (v1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Reference Data (public/cached)
    Route::get('depots', [ReferenceDataController::class, 'depots']);
    Route::get('options', [ReferenceDataController::class, 'options']);
    Route::get('app-content', AppContentController::class)
        ->middleware('throttle:60,1');
    Route::get('maps-config', GoogleMapsConfigController::class)
        ->middleware('throttle:60,1');
    Route::get('google-auth-config', GoogleAuthConfigController::class)
        ->middleware('throttle:60,1');
    Route::get('app-content/assets/{assetId}', AppContentAssetController::class)
        ->where('assetId', '[0-9a-fA-F-]{36}')
        ->middleware('throttle:120,1');
    Route::post('installations', [AppInstallationController::class, 'store'])
        ->middleware('throttle:30,1');

    // Pricing Quotes (rate-limited)
    Route::post('quotes', [QuoteController::class, 'store'])
        ->middleware('throttle:30,1'); // 30 quotes per minute

    // Signed photo view URL
    Route::get('job-photos/{photo}', [JobPhotoController::class, 'show'])
        ->name('api.v1.job-photos.show')
        ->middleware('signed');
    Route::get('profile-photos/{user}', [AvatarController::class, 'show'])
        ->name('api.v1.avatars.show')
        ->middleware('signed');

    // Paystack Webhook (public with signature check)
    Route::post('webhooks/paystack', [PaystackWebhookController::class, 'handle'])
        ->middleware('throttle:120,1')
        ->name('api.v1.webhooks.paystack');

    // Guest Auth routes (rate-limited)
    Route::prefix('auth')->group(function () {
        Route::post('google', [AuthController::class, 'google'])
            ->middleware('throttle:10,1'); // 10 attempts per minute
        Route::post('test-customer', [AuthController::class, 'testCustomer'])
            ->middleware('throttle:10,1');
        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:5,1');
        Route::post('email/login', [AuthController::class, 'emailLogin'])
            ->middleware('throttle:10,1');
        Route::post('email/verification-notification', [AuthController::class, 'resendEmailVerification'])
            ->middleware('throttle:5,1');
        Route::post('email/simulate-verification', [AuthController::class, 'simulateEmailVerification'])
            ->middleware('throttle:5,1');
        Route::get('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware(['signed', 'throttle:10,1'])
            ->name('verification.verify');
        Route::post('password/forgot', [AuthController::class, 'requestPasswordReset'])
            ->middleware('throttle:5,1');
        Route::post('password/reset', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:5,1');
    });

    // Authenticated routes
    Route::middleware(['auth:sanctum', EnsureActiveUser::class])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('me', [ProfileController::class, 'show']);
        Route::patch('me', [ProfileController::class, 'update']);
        Route::post('me/email/reverify', [ProfileController::class, 'reverifyEmail'])
            ->middleware('throttle:5,1');
        Route::post('me/email/change', [ProfileController::class, 'changeEmail'])
            ->middleware('throttle:5,1');
        Route::patch('me/email-consent', [ProfileController::class, 'updateEmailContactConsent'])
            ->middleware('throttle:10,1');
        Route::delete('me', [ProfileController::class, 'deactivate'])->middleware('throttle:5,1');
        Route::patch('me/preferences', [ProfileController::class, 'updatePreferences']);
        Route::get('me/notifications', [NotificationController::class, 'index']);
        Route::post('me/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('me/notifications/{notificationId}/read', [NotificationController::class, 'markRead'])
            ->where('notificationId', '[0-9a-fA-F-]{36}');
        Route::post('me/avatar', [AvatarUploadController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('me/avatar', [AvatarUploadController::class, 'destroy']);
        Route::get('me/devices', [DeviceSessionController::class, 'index']);
        Route::delete('me/devices/{token}', [DeviceSessionController::class, 'destroy'])
            ->whereNumber('token');
        Route::post('me/phone-verification/demo-code', [DemoPhoneVerificationController::class, 'sendCode'])
            ->middleware('throttle:3,1');
        Route::post('me/phone-verification/verify', [DemoPhoneVerificationController::class, 'verify'])
            ->middleware('throttle:5,1');
        Route::post('me/phone-verification/simulate', [DemoPhoneVerificationController::class, 'simulate'])
            ->middleware('throttle:5,1');
        Route::get('me/kyc', [KycSubmissionController::class, 'show']);
        Route::post('me/kyc', [KycSubmissionController::class, 'store'])
            ->middleware('throttle:3,60');
        Route::get('me/places', [SavedPlaceController::class, 'index']);
        Route::post('me/places', [SavedPlaceController::class, 'store']);
        Route::put('me/places/{place}', [SavedPlaceController::class, 'update'])->whereNumber('place');
        Route::delete('me/places/{place}', [SavedPlaceController::class, 'destroy'])->whereNumber('place');
        Route::get('me/refund-details', [RefundDetailsController::class, 'index']);
        Route::post('me/refund-details/{refundDetailsRequest}/submit', [RefundDetailsController::class, 'submit'])
            ->whereNumber('refundDetailsRequest');

        // Push Device Tokens
        Route::post('devices', [DeviceTokenController::class, 'store']);
        Route::delete('devices', [DeviceTokenController::class, 'destroy']);

        // Customer Jobs
        Route::get('job-drafts', [JobDraftController::class, 'index']);
        Route::post('job-drafts', [JobDraftController::class, 'store'])
            ->middleware('throttle:60,1');
        Route::patch('job-drafts/{draftId}', [JobDraftController::class, 'update'])
            ->whereNumber('draftId')
            ->middleware('throttle:120,1');
        Route::delete('job-drafts/{draftId}', [JobDraftController::class, 'destroy'])
            ->whereNumber('draftId');
        Route::get('jobs', [JobController::class, 'index']);
        Route::post('jobs', [JobController::class, 'store'])
            ->middleware(EnsureApprovedCustomerKyc::class);
        Route::get('jobs/{job}', [JobController::class, 'show']);
        Route::post('jobs/{job}/cancel', [JobController::class, 'cancel'])
            ->middleware('throttle:10,1');
        Route::post('jobs/{job}/load-approval', [JobController::class, 'decideLoadApproval'])
            ->middleware('throttle:10,1');
        Route::post('jobs/{job}/pay', [PaymentController::class, 'pay'])
            ->middleware('throttle:10,1');

        // Rider Application & Profile
        Route::prefix('rider')->group(function () {
            Route::post('apply', [RiderApplicationController::class, 'apply'])
                ->middleware('throttle:5,1');
            Route::get('profile', [RiderApplicationController::class, 'profile']);
            Route::patch('availability', [RiderApplicationController::class, 'toggleAvailability']);

            // Rider Assigned Jobs & Lifecycle
            Route::prefix('jobs')->group(function () {
                Route::get('/', [RiderJobController::class, 'index']);
                Route::get('{job}', [RiderJobController::class, 'show']);
                Route::post('{job}/status', [RiderJobController::class, 'updateStatus']);
                Route::post('{job}/verify-load', [RiderJobController::class, 'verifyLoad'])
                    ->middleware('throttle:20,1');
                Route::post('{job}/photos', [RiderJobController::class, 'uploadPhoto'])
                    ->middleware('throttle:20,1');
                Route::post('{job}/verify-pin', [RiderJobController::class, 'verifyPin'])
                    ->middleware('throttle:10,1');
            });
        });
    });
});

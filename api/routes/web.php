<?php

use App\Http\Controllers\Admin\AdminActionController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDataController;
use App\Http\Controllers\Admin\AdminIntegrationController;
use App\Http\Controllers\Admin\AdminIntegrationCredentialsController;
use App\Http\Controllers\Admin\AdminKycController;
use App\Http\Controllers\Admin\AdminRefundDetailsController;
use App\Http\Controllers\Admin\AdminRiderController;
use App\Http\Controllers\Admin\AdminTotpController;
use App\Http\Controllers\Admin\AdminWebAuthnController;
use App\Http\Controllers\Admin\AppContentController;
use App\Http\Controllers\Admin\BrandingAssetController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\PaymentCallbackController;
use App\Http\Middleware\EnsureAdmin;
use App\Models\Rider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', LandingPageController::class);
Route::get('/downloads/pikit.apk', AppDownloadController::class);
Route::get('/downloads/pikit-p2.apk', AppDownloadController::class);

Route::get('/payments/callback', PaymentCallbackController::class)
    ->name('payments.callback');

Route::get('/admin/login', [AdminAuthController::class, 'showLogin'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:10,1')->name('admin.login.submit');
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('admin.logout');
Route::get('/admin/branding-assets/{kind}', BrandingAssetController::class)
    ->whereIn('kind', ['icon', 'favicon'])
    ->name('admin.branding.assets');

Route::middleware(['auth', EnsureAdmin::class])->prefix('admin')->group(function () {
    Route::get('/api/sections/{section}', [AdminDataController::class, 'index'])->name('admin.api.sections');
    Route::get('/api/dashboard/activity', [AdminDataController::class, 'dashboardActivity'])
        ->name('admin.api.dashboard.activity');
    Route::get('/api/notifications/unread-count', [AdminDataController::class, 'notificationCount'])
        ->name('admin.api.notifications.unread-count');
    Route::patch('/api/notifications/{notificationId}/read', [AdminDataController::class, 'markNotificationRead'])
        ->where('notificationId', '[0-9a-fA-F-]{36}')
        ->name('admin.api.notifications.read');
    Route::get('/api/integrations/credentials', AdminIntegrationCredentialsController::class)
        ->name('admin.api.integrations.credentials');
    Route::post('/api/integrations/{provider}/test', AdminIntegrationController::class)
        ->whereIn('provider', ['google-routes', 'paystack', 'google-signin', 'brevo-email'])
        ->middleware('throttle:5,1')
        ->name('admin.api.integrations.test');
    Route::get('/api/app-content/assets/{assetId}', [AppContentController::class, 'previewAsset'])
        ->where('assetId', '[0-9a-fA-F-]{36}')
        ->name('admin.api.app-content.assets.preview');
    Route::post('/api/app-content/draft', [AppContentController::class, 'saveDraft'])
        ->name('admin.api.app-content.draft');
    Route::post('/api/app-content/publish', [AppContentController::class, 'publish'])
        ->name('admin.api.app-content.publish');
    Route::post('/api/app-content/assets', [AppContentController::class, 'uploadAsset'])
        ->middleware('throttle:10,1')
        ->name('admin.api.app-content.assets.upload');
    Route::get('/api/jobs/{job}', [AdminDataController::class, 'jobDetail'])->name('admin.api.jobs.show');
    Route::get('/api/customers/{customer}', [AdminDataController::class, 'customerDetail'])->name('admin.api.customers.show');
    Route::post('/api/actions/{action}/{record?}', AdminActionController::class)
        ->where('action', '[A-Za-z0-9._-]+')
        ->where('record', '[0-9]+')
        ->name('admin.api.actions');
    Route::get('/api/admin-security', [AdminWebAuthnController::class, 'status'])->name('admin.api.security.status');
    Route::get('/api/admin-security/totp/status', [AdminTotpController::class, 'status'])->name('admin.api.security.totp.status');
    Route::post('/api/admin-security/totp/setup', [AdminTotpController::class, 'setup'])
        ->middleware('throttle:5,1')
        ->name('admin.api.security.totp.setup');
    Route::post('/api/admin-security/totp/enable', [AdminTotpController::class, 'enable'])
        ->middleware('throttle:10,1')
        ->name('admin.api.security.totp.enable');
    Route::post('/api/admin-security/totp/verify', [AdminTotpController::class, 'verify'])
        ->middleware('throttle:10,1')
        ->name('admin.api.security.totp.verify');
    Route::post('/api/admin-security/totp/delete', [AdminTotpController::class, 'delete'])
        ->middleware('throttle:5,1')
        ->name('admin.api.security.totp.delete');
    Route::post('/api/admin-security/passkey/options', [AdminWebAuthnController::class, 'registrationOptions'])
        ->middleware('throttle:10,1')
        ->name('admin.api.security.passkey.options');
    Route::post('/api/admin-security/passkey', [AdminWebAuthnController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('admin.api.security.passkey.register');
    Route::post('/api/webauthn/assertion/options', [AdminWebAuthnController::class, 'assertionOptions'])
        ->middleware('throttle:20,1')
        ->name('admin.api.webauthn.assertion.options');
    Route::post('/api/webauthn/assertion', [AdminWebAuthnController::class, 'verifyAssertion'])
        ->middleware('throttle:20,1')
        ->name('admin.api.webauthn.assertion.verify');
    Route::post('/api/webauthn/simulate', [AdminWebAuthnController::class, 'simulate'])
        ->middleware('throttle:5,1')
        ->name('admin.api.webauthn.simulate');
    Route::get('/api/kyc/{submission}', [AdminKycController::class, 'show'])
        ->whereNumber('submission')
        ->name('admin.api.kyc.show');
    Route::get('/api/kyc/{submission}/document', [AdminKycController::class, 'document'])
        ->whereNumber('submission')
        ->name('admin.api.kyc.document');
    Route::post('/api/kyc/{submission}/replacement-request', [AdminKycController::class, 'requestDocumentReplacement'])
        ->whereNumber('submission')
        ->name('admin.api.kyc.replacement-request');
    Route::post('/api/kyc/{submission}/security-checks', [AdminKycController::class, 'updateSecurityCheck'])
        ->whereNumber('submission')
        ->name('admin.api.kyc.security-checks');
    Route::post('/api/kyc/{submission}/hold', [AdminKycController::class, 'hold'])
        ->whereNumber('submission')
        ->name('admin.api.kyc.hold');
    Route::post('/api/kyc/{submission}/review', [AdminKycController::class, 'review'])
        ->whereNumber('submission')
        ->name('admin.api.kyc.review');
    Route::post('/api/riders', [AdminRiderController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('admin.api.riders.store');
    Route::get('/api/riders/{rider}/activity', [AdminDataController::class, 'riderActivity'])
        ->whereNumber('rider')
        ->name('admin.api.riders.activity');
    Route::post('/api/riders/{rider}/password-reset', [AdminRiderController::class, 'sendPasswordResetLink'])
        ->whereNumber('rider')
        ->middleware('throttle:5,1')
        ->name('admin.api.riders.password-reset');
    Route::get('/api/refund-details/{detailsRequest}', [AdminRefundDetailsController::class, 'show'])
        ->whereNumber('detailsRequest')
        ->name('admin.api.refund-details.show');

    Route::get('/riders/create', fn () => view('admin.app', ['adminSection' => 'rider-create']))
        ->name('admin.riders.create');

    Route::get('/riders/{rider}/document', function (Rider $rider) {
        abort_if(blank($rider->id_document_path) || ! Storage::disk('private')->exists($rider->id_document_path), 404);

        return Storage::disk('private')->download($rider->id_document_path);
    })->middleware('signed')->name('admin.riders.document');

    Route::get('/', fn () => view('admin.app', ['adminSection' => 'dashboard']))
        ->name('admin.dashboard');

    Route::get('/{section}', fn (string $section) => view('admin.app', ['adminSection' => $section]))
        ->whereIn('section', [
            'jobs',
            'assign-queue',
            'riders',
            'payouts',
            'payments',
            'refunds',
            'webhooks',
            'disputes',
            'customers',
            'depots',
            'service-areas',
            'integrations',
            'email-api',
            'pricing',
            'branding',
            'app-content',
            'admins',
            'audit-logs',
            'notifications',
            'kyc',
            'admin-security',
        ])
        ->name('admin.section');
});

Route::get('/{path}', FrontendController::class)
    ->where('path', '.*');

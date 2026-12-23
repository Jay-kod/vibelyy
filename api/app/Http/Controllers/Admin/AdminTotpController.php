<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FAQRCode\Google2FA;

class AdminTotpController
{
    public function status(Request $request): JsonResponse
    {
        return response()->json([
            'enabled' => $request->user()->admin_totp_enabled_at !== null,
        ]);
    }

    public function setup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'reset' => ['sometimes', 'boolean'],
            'code' => ['nullable', 'digits:6'],
            'reset_confirmed' => ['sometimes', 'accepted'],
            'reset_confirmed_again' => ['sometimes', 'accepted'],
        ]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => ['The administrator password is incorrect.']]);
        }

        $reset = (bool) ($data['reset'] ?? false);
        $enabled = $request->user()->admin_totp_enabled_at !== null;
        if ($enabled && ! $reset) {
            abort(409, 'Google Authenticator is already active. Choose reset explicitly.');
        }
        if ($reset) {
            abort_unless($enabled, 409, 'Google Authenticator is not active.');
            abort_unless(($data['reset_confirmed'] ?? null) === true || ($data['reset_confirmed'] ?? null) === 'true' || ($data['reset_confirmed'] ?? null) === 1, 422, 'The first reset confirmation is required.');
            abort_unless(($data['reset_confirmed_again'] ?? null) === true || ($data['reset_confirmed_again'] ?? null) === 'true' || ($data['reset_confirmed_again'] ?? null) === 1, 422, 'The second reset confirmation is required.');

            $secret = $request->user()->admin_totp_secret;
            abort_unless(is_string($secret), 409, 'Authenticator setup is incomplete.');
            abort_unless((new Google2FA)->verifyKey($secret, $data['code'] ?? ''), 422, 'The current authenticator code is invalid.');
        }

        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $request->session()->put('admin.totp.setup_secret', $secret);
        $request->session()->put('admin.totp.setup_expires_at', now()->addMinutes(10)->timestamp);

        return response()->json([
            'secret' => $secret,
            'qr' => $google2fa->getQRCodeInline(
                config('app.name', 'Pikit'),
                $request->user()->email,
                $secret,
            ),
        ]);
    }

    public function enable(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $secret = $request->session()->pull('admin.totp.setup_secret');
        $expiresAt = $request->session()->pull('admin.totp.setup_expires_at', 0);
        abort_unless(is_string($secret) && $expiresAt >= now()->timestamp, 419, 'Authenticator setup expired. Start again.');

        $google2fa = new Google2FA;
        abort_unless($google2fa->verifyKey($secret, $data['code']), 422, 'Authenticator code is invalid.');

        $request->user()->forceFill([
            'admin_totp_secret' => $secret,
            'admin_totp_enabled_at' => now(),
        ])->save();

        return response()->json(['message' => 'Google Authenticator registered.']);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
            'purpose' => [
                'required',
                'string',
                'max:100',
                'regex:/^(?:kyc:[0-9]+|refund-details:[0-9]+|admin-action:[A-Za-z0-9._-]+|app-content:publish|admin-security:reverify)$/',
            ],
        ]);

        $secret = $request->user()->admin_totp_secret;
        abort_unless(is_string($secret) && $request->user()->admin_totp_enabled_at, 409, 'Register Google Authenticator before this action.');

        $google2fa = new Google2FA;
        abort_unless($google2fa->verifyKey($secret, $data['code']), 422, 'Authenticator code is invalid.');

        $lastCodeHash = $request->session()->get('admin.totp.last_code_hash');
        $lastUsedAt = (int) $request->session()->get('admin.totp.last_used_at', 0);
        $codeHash = hash('sha256', $data['code']);
        abort_if(
            is_string($lastCodeHash)
            && hash_equals($lastCodeHash, $codeHash)
            && $lastUsedAt >= now()->subSeconds(30)->timestamp,
            422,
            'This authenticator code was just used. Wait for the next code.',
        );

        $request->session()->put('admin.totp.step_up', [
            'admin_id' => $request->user()->id,
            'purpose' => $data['purpose'],
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
        $request->session()->put('admin.totp.last_code_hash', $codeHash);
        $request->session()->put('admin.totp.last_used_at', now()->timestamp);

        return response()->json(['message' => 'Authenticator verified.', 'expires_in' => 300]);
    }

    public function delete(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
            'confirmed' => ['accepted'],
        ]);

        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => ['The administrator password is incorrect.']]);
        }

        $secret = $request->user()->admin_totp_secret;
        abort_unless(is_string($secret) && $request->user()->admin_totp_enabled_at, 409, 'Google Authenticator is not active.');
        abort_unless((new Google2FA)->verifyKey($secret, $data['code']), 422, 'The current authenticator code is invalid.');

        $request->user()->forceFill([
            'admin_totp_secret' => null,
            'admin_totp_enabled_at' => null,
        ])->save();

        self::clearStepUp($request);

        return response()->json(['message' => 'Google Authenticator deleted.']);
    }

    public static function hasStepUp(Request $request, string $purpose): bool
    {
        $state = $request->session()->get('admin.totp.step_up');

        return is_array($state)
            && ($state['admin_id'] ?? null) === $request->user()?->id
            && ($state['purpose'] ?? null) === $purpose
            && ($state['expires_at'] ?? 0) >= now()->timestamp;
    }

    public static function clearStepUp(Request $request): void
    {
        $request->session()->forget('admin.totp.step_up');
    }
}

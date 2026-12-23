<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RegisterAdminPasskeyRequest;
use App\Http\Requests\Admin\StoreAdminPasskeyRequest;
use App\Http\Requests\Admin\VerifyAdminPasskeyRequest;
use App\Services\Admin\AuditLogger;
use App\Services\Security\AdminWebAuthnService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Webauthn\Exception\WebauthnException;

class AdminWebAuthnController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        return response()->json([
            'credential_count' => $request->user()->webauthnCredentials()->count(),
            'step_up_available' => $request->user()->webauthnCredentials()->exists(),
        ]);
    }

    public function registrationOptions(
        RegisterAdminPasskeyRequest $request,
        AdminWebAuthnService $webauthn,
    ): JsonResponse {
        if (! $request->user()->password || ! Hash::check($request->validated('password'), $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => ['Confirm your administrator password to add a passkey.'],
            ]);
        }

        $origin = $request->getSchemeAndHttpHost();
        $challenge = Base64UrlSafe::encodeUnpadded(random_bytes(32));
        $options = $webauthn->createOptions($origin, $request->user(), $challenge);
        $serializedOptions = $webauthn->serializer()->serialize($options, 'json');

        $request->session()->put('admin.webauthn.registration', [
            'options' => $serializedOptions,
            'origin' => $origin,
            'expires_at' => now()->addMinutes(2)->timestamp,
        ]);

        return response()->json(['options' => json_decode($serializedOptions, true, flags: JSON_THROW_ON_ERROR)]);
    }

    public function register(
        StoreAdminPasskeyRequest $request,
        AdminWebAuthnService $webauthn,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $state = $request->session()->pull('admin.webauthn.registration');
        abort_unless(
            is_array($state)
            && ($state['expires_at'] ?? 0) >= now()->timestamp
            && hash_equals((string) ($state['origin'] ?? ''), $request->getSchemeAndHttpHost()),
            419,
            'The passkey registration expired. Start again.',
        );

        try {
            $record = $webauthn->verifyRegistration(
                $request->validated('credential'),
                $state['options'],
                $request->getHost(),
            );
            try {
                $credential = $webauthn->storeCredential($request->user(), $record);
            } catch (QueryException $exception) {
                if (($exception->errorInfo[0] ?? null) === '23000') {
                    throw ValidationException::withMessages([
                        'credential' => ['This passkey is already registered.'],
                    ]);
                }
                throw $exception;
            }
        } catch (WebauthnException|ExceptionInterface|\InvalidArgumentException|\JsonException) {
            throw ValidationException::withMessages([
                'credential' => ['The platform authenticator response could not be verified. Try again.'],
            ]);
        }

        $auditLogger->record($request->user(), 'admin.passkey_registered', $credential, null, [
            'admin_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Admin passkey registered.',
            'credential_count' => $request->user()->webauthnCredentials()->count(),
        ], Response::HTTP_CREATED);
    }

    public function assertionOptions(Request $request, AdminWebAuthnService $webauthn): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:100', 'regex:/^(kyc|refund-details):[0-9]+$/'],
        ]);
        abort_if(! $request->user()->webauthnCredentials()->exists(), 409, 'Register an admin passkey before reviewing sensitive data.');

        $origin = $request->getSchemeAndHttpHost();
        $challenge = Base64UrlSafe::encodeUnpadded(random_bytes(32));
        $options = $webauthn->requestOptions($origin, $request->user(), $challenge);
        $serializedOptions = $webauthn->serializer()->serialize($options, 'json');

        $request->session()->put('admin.webauthn.assertion', [
            'options' => $serializedOptions,
            'origin' => $origin,
            'purpose' => $data['purpose'],
            'expires_at' => now()->addMinutes(2)->timestamp,
        ]);

        return response()->json(['options' => json_decode($serializedOptions, true, flags: JSON_THROW_ON_ERROR)]);
    }

    public function simulate(Request $request): JsonResponse
    {
        abort_unless(app()->environment('local'), 404);

        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:100', 'regex:/^(kyc|refund-details):[0-9]+$/'],
        ]);

        $request->session()->put('admin.webauthn.step_up', [
            'admin_id' => $request->user()->id,
            'purpose' => $data['purpose'],
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        return response()->json([
            'message' => 'Local passkey verification simulated.',
            'expires_in' => 300,
        ]);
    }

    public function verifyAssertion(
        VerifyAdminPasskeyRequest $request,
        AdminWebAuthnService $webauthn,
        AuditLogger $auditLogger,
    ): JsonResponse {
        $state = $request->session()->pull('admin.webauthn.assertion');
        abort_unless(
            is_array($state)
            && ($state['expires_at'] ?? 0) >= now()->timestamp
            && hash_equals((string) ($state['origin'] ?? ''), $request->getSchemeAndHttpHost())
            && hash_equals((string) ($state['purpose'] ?? ''), $request->validated('purpose')),
            419,
            'The passkey check expired. Start again.',
        );

        $credentialId = $request->validated('credential.id');
        $storedCredential = $request->user()->webauthnCredentials()
            ->where('credential_id', $credentialId)
            ->first();
        abort_unless($storedCredential, 403, 'This passkey is not registered to your administrator account.');

        try {
            $record = $webauthn->verifyAssertion(
                $request->validated('credential'),
                $state['options'],
                $storedCredential,
                $request->getHost(),
            );
        } catch (WebauthnException|ExceptionInterface|\InvalidArgumentException|\JsonException) {
            throw ValidationException::withMessages([
                'credential' => ['The platform authenticator response could not be verified. Try again.'],
            ]);
        }

        $webauthn->persistCredential($storedCredential, $record);
        $request->session()->put('admin.webauthn.step_up', [
            'admin_id' => $request->user()->id,
            'purpose' => $state['purpose'],
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
        $auditLogger->record($request->user(), 'admin.sensitive_access_verified', $storedCredential, null, [
            'purpose' => $state['purpose'],
        ]);

        return response()->json(['message' => 'Admin passkey verified.', 'expires_in' => 300]);
    }

    public static function hasStepUp(Request $request, string $purpose): bool
    {
        $state = $request->session()->get('admin.webauthn.step_up');

        return is_array($state)
            && ($state['admin_id'] ?? null) === $request->user()?->id
            && ($state['purpose'] ?? null) === $purpose
            && ($state['expires_at'] ?? 0) >= now()->timestamp;
    }

    public static function clearStepUp(Request $request): void
    {
        $request->session()->forget('admin.webauthn.step_up');
    }
}

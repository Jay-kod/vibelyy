<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserGoogleIdentity;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ReverifyCustomerEmail
{
    public function __construct(
        protected GoogleAuthService $googleAuthService
    ) {}

    public function execute(User $user, string $idToken): User
    {
        if ($user->role !== UserRole::CUSTOMER) {
            throw new AuthorizationException('Only customer accounts can manage sign-in email verification.');
        }

        if (! $user->email_contact_consented) {
            throw ValidationException::withMessages([
                'consent' => ['Consent to use this email for Pikit service communications before verifying it.'],
            ]);
        }

        $this->ensureRealGoogleAccount($user);
        $payload = $this->googleAuthService->verifyIdToken($idToken);
        $googleId = $payload['sub'];
        $email = strtolower(trim($payload['email']));

        if ($googleId !== $user->google_id || strcasecmp($email, $user->email) !== 0) {
            throw ValidationException::withMessages([
                'email' => ['Sign in with the Google account that currently owns this Pikit email to verify it again.'],
            ]);
        }

        $identity = UserGoogleIdentity::query()->where('google_id', $googleId)->first();
        if ($identity && ($identity->user_id !== $user->id || $identity->retired_at !== null)) {
            throw ValidationException::withMessages([
                'email' => ['This Google account is no longer linked to your Pikit account.'],
            ]);
        }

        if (! $identity) {
            $user->googleIdentities()->create([
                'google_id' => $googleId,
                'email' => $user->email,
            ]);
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function ensureRealGoogleAccount(User $user): void
    {
        if (! is_string($user->google_id) || str_starts_with($user->google_id, 'pikit_local_test_customer_')) {
            throw ValidationException::withMessages([
                'email' => ['The local test account has no real Google identity to verify. Sign in with your Google account in the Pikit app.'],
            ]);
        }
    }
}

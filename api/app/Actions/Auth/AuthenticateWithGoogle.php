<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserGoogleIdentity;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthenticateWithGoogle
{
    public function __construct(
        protected GoogleAuthService $googleAuthService
    ) {}

    /**
     * Authenticate or register a user with their Google ID token.
     *
     * @return array{user: User, token: string, is_profile_complete: bool}
     */
    public function execute(string $idToken, ?string $deviceName = 'mobile'): array
    {
        $payload = $this->googleAuthService->verifyIdToken($idToken);

        $googleId = $payload['sub'];
        $email = $payload['email'];
        $name = $payload['name'] ?? explode('@', $email)[0];
        $avatarUrl = $payload['picture'] ?? null;

        $email = strtolower(trim($email));
        $identity = UserGoogleIdentity::query()->where('google_id', $googleId)->first();

        if ($identity?->retired_at) {
            throw new AuthorizationException('This Google account is no longer linked. Sign in with your current Pikit email.');
        }

        $user = $identity?->user ?? User::query()->where('google_id', $googleId)->first();

        if (! $user) {
            if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['This Google email is already linked to another Pikit account.'],
                ]);
            }

            $user = DB::transaction(function () use ($googleId, $email, $name, $avatarUrl): User {
                $newUser = new User([
                    'google_id' => $googleId,
                    'email' => $email,
                    'name' => $name,
                    'avatar_url' => $avatarUrl,
                ]);
                $newUser->forceFill(['email_verified_at' => now()]);
                $newUser->role = UserRole::CUSTOMER;
                $newUser->status = UserStatus::ACTIVE;
                $newUser->save();
                $newUser->googleIdentities()->create([
                    'google_id' => $googleId,
                    'email' => $email,
                ]);

                return $newUser;
            });
        } else {
            if ($user->status !== UserStatus::ACTIVE) {
                throw new AuthorizationException('This account is suspended. Contact support to restore access.');
            }

            if ($user->google_id !== $googleId) {
                throw new AuthorizationException('This Google account is no longer the sign-in identity for this Pikit account.');
            }

            if (! $identity) {
                $identity = $user->googleIdentities()->create([
                    'google_id' => $googleId,
                    'email' => $user->email,
                ]);
            }

            $user->fill([
                'name' => $name,
                'avatar_url' => $avatarUrl,
            ]);

            if (strcasecmp($user->email, $email) === 0) {
                $user->forceFill(['email_verified_at' => now()]);
                $identity->update(['email' => $email]);
            }

            $user->save();
        }

        // Issue Sanctum personal access token
        $token = $user->createToken($deviceName ?? 'mobile')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'is_profile_complete' => $user->profile_completed_at !== null,
        ];
    }
}

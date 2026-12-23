<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserGoogleIdentity;
use App\Services\Auth\GoogleAuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeCustomerEmail
{
    public function __construct(
        protected GoogleAuthService $googleAuthService
    ) {}

    public function execute(User $user, string $idToken): User
    {
        if ($user->role !== UserRole::CUSTOMER) {
            throw new AuthorizationException('Only customer accounts can change their sign-in email.');
        }

        if (! $user->email_contact_consented) {
            throw ValidationException::withMessages([
                'consent' => ['Consent to use this email for Pikit service communications before changing it.'],
            ]);
        }

        if (! is_string($user->google_id) || str_starts_with($user->google_id, 'pikit_local_test_customer_')) {
            throw ValidationException::withMessages([
                'email' => ['The local test account cannot change its sign-in email. Sign in with your Google account in the Pikit app.'],
            ]);
        }

        $payload = $this->googleAuthService->verifyIdToken($idToken);
        $googleId = $payload['sub'];
        $email = strtolower(trim($payload['email']));

        if (strcasecmp($email, $user->email) === 0) {
            throw ValidationException::withMessages([
                'email' => ['This is already your current email. Choose the option to reverify it instead.'],
            ]);
        }

        return DB::transaction(function () use ($user, $googleId, $email): User {
            $customer = User::query()->lockForUpdate()->findOrFail($user->id);
            $availableAt = $customer->emailChangeAvailableAt();

            if ($availableAt && $availableAt->isFuture()) {
                throw ValidationException::withMessages([
                    'email' => ['You can change your sign-in email again after '.$availableAt->toDateString().'.'],
                ]);
            }

            if (User::withTrashed()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->whereKeyNot($customer->id)
                ->exists()) {
                throw ValidationException::withMessages([
                    'email' => ['This email is already linked to another Pikit account.'],
                ]);
            }

            $identity = UserGoogleIdentity::query()
                ->where('google_id', $googleId)
                ->lockForUpdate()
                ->first();

            if ($identity && $identity->user_id !== $customer->id) {
                throw ValidationException::withMessages([
                    'email' => ['This Google account is already linked to another Pikit account.'],
                ]);
            }

            UserGoogleIdentity::query()
                ->where('user_id', $customer->id)
                ->whereNull('retired_at')
                ->update(['retired_at' => now(), 'updated_at' => now()]);

            if ($identity) {
                $identity->forceFill([
                    'email' => $email,
                    'retired_at' => null,
                ])->save();
            } else {
                $identity = new UserGoogleIdentity([
                    'google_id' => $googleId,
                    'email' => $email,
                ]);
                $customer->googleIdentities()->save($identity);
            }

            $customer->forceFill([
                'google_id' => $googleId,
                'email' => $email,
                'email_verified_at' => now(),
                'email_changed_at' => now(),
            ])->save();

            return $customer->fresh();
        });
    }
}

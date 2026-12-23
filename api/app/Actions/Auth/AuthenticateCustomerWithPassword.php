<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticateCustomerWithPassword
{
    /**
     * @return array{user: User, token: string, is_profile_complete: bool}
     */
    public function execute(string $email, string $password, ?string $deviceName = 'web'): array
    {
        $user = User::query()->where('email', strtolower(trim($email)))->first();

        if (
            ! $user
            || ! in_array($user->role, [UserRole::CUSTOMER, UserRole::RIDER], true)
            || ! is_string($user->password)
            || ! Hash::check($password, $user->password)
        ) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if ($user->status !== UserStatus::ACTIVE) {
            throw new AuthorizationException('This account is suspended. Contact support to restore access.');
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => ['Verify your email using the link we sent before signing in.'],
            ]);
        }

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName ?? 'web')->plainTextToken,
            'is_profile_complete' => $user->profile_completed_at !== null,
        ];
    }
}

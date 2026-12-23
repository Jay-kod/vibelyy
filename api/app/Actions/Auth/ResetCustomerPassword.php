<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResetCustomerPassword
{
    public function execute(array $credentials): void
    {
        $user = User::query()
            ->where('email', strtolower(trim($credentials['email'])))
            ->whereIn('role', [UserRole::CUSTOMER->value, UserRole::RIDER->value])
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        $status = Password::reset($credentials, function (User $user, string $password): void {
            if (! in_array($user->role, [UserRole::CUSTOMER, UserRole::RIDER], true)) {
                return;
            }

            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();
            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['This password reset link is invalid or has expired.'],
            ]);
        }
    }
}

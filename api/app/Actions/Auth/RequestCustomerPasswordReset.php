<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Password;

class RequestCustomerPasswordReset
{
    public function execute(string $email): void
    {
        $user = User::query()
            ->where('email', strtolower(trim($email)))
            ->whereIn('role', [UserRole::CUSTOMER->value, UserRole::RIDER->value])
            ->first();

        if ($user) {
            Password::sendResetLink(['email' => $user->email]);
        }
    }
}

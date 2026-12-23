<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

class RegisterCustomerWithEmail
{
    public function execute(array $data): User
    {
        $user = new User([
            'google_id' => null,
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
        ]);
        $user->forceFill([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ])->save();

        $user->sendEmailVerificationNotification();

        return $user->fresh();
    }
}

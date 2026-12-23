<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

class AuthenticateTestCustomer
{
    /**
     * @return array{user: User, token: string, is_profile_complete: bool}
     */
    public function execute(): array
    {
        abort_unless(app()->environment('local'), 404);

        $user = User::query()
            ->where('email', config('pikit.test_customer.email'))
            ->first();

        abort_unless(
            $user
                && $user->role === UserRole::CUSTOMER
                && $user->status === UserStatus::ACTIVE,
            404,
            'The local test customer is not available. Seed it with TestCustomerSeeder.'
        );

        return [
            'user' => $user,
            'token' => $user->createToken('pikit-local-test')->plainTextToken,
            'is_profile_complete' => $user->profile_completed_at !== null,
        ];
    }
}

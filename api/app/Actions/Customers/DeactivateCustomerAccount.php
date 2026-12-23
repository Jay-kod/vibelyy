<?php

namespace App\Actions\Customers;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class DeactivateCustomerAccount
{
    public function execute(User $user): User
    {
        return DB::transaction(function () use ($user): User {
            $customer = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ($customer->role !== UserRole::CUSTOMER || $customer->status !== UserStatus::ACTIVE) {
                throw new AuthorizationException('This customer account cannot be deactivated.');
            }

            $customer->status = UserStatus::SUSPENDED;
            $customer->save();
            $customer->tokens()->delete();
            $customer->deviceTokens()->delete();

            app(AuditLogger::class)->record(
                $customer,
                'customer.account_deactivated',
                $customer,
                ['status' => UserStatus::ACTIVE->value],
                ['status' => UserStatus::SUSPENDED->value],
            );

            return $customer->fresh();
        });
    }
}

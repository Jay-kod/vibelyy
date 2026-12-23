<?php

namespace App\Actions\Customers;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SuspendCustomer
{
    public function execute(User $customer, User $admin, string $reason): User
    {
        if ($admin->role !== UserRole::ADMIN || $customer->role !== UserRole::CUSTOMER) {
            throw ValidationException::withMessages([
                'customer' => ['Only administrators can suspend customer accounts.'],
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['A suspension reason is required.'],
            ]);
        }

        if ($customer->status === UserStatus::SUSPENDED) {
            throw ValidationException::withMessages([
                'customer' => ['This account is already suspended.'],
            ]);
        }

        return DB::transaction(function () use ($customer, $admin, $reason) {
            $customer->status = UserStatus::SUSPENDED;
            $customer->save();

            app(AuditLogger::class)->record(
                $admin,
                'customer.suspended',
                $customer,
                ['status' => UserStatus::ACTIVE->value],
                ['status' => UserStatus::SUSPENDED->value, 'reason' => trim($reason)],
            );

            return $customer->fresh();
        });
    }
}

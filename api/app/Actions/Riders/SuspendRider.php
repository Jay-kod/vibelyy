<?php

namespace App\Actions\Riders;

use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Rider;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SuspendRider
{
    public function execute(Rider $rider, User $admin, string $reason): Rider
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can suspend riders.'],
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['A suspension reason is required.'],
            ]);
        }

        if ($rider->status === RiderStatus::SUSPENDED) {
            throw ValidationException::withMessages([
                'rider' => ['This rider is already suspended.'],
            ]);
        }

        return DB::transaction(function () use ($rider, $admin, $reason) {
            $before = [
                'status' => $rider->status->value,
                'is_available' => $rider->is_available,
            ];

            $rider->status = RiderStatus::SUSPENDED;
            $rider->is_available = false;
            $rider->save();

            app(AuditLogger::class)->record(
                $admin,
                'rider.suspended',
                $rider,
                $before,
                [
                    'status' => $rider->status->value,
                    'is_available' => false,
                    'reason' => trim($reason),
                ],
            );

            return $rider->fresh(['user']);
        });
    }
}

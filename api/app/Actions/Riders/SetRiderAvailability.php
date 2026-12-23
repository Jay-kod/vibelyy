<?php

namespace App\Actions\Riders;

use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Rider;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetRiderAvailability
{
    public function execute(Rider $rider, User $admin, bool $isAvailable): Rider
    {
        if ($admin->role !== UserRole::ADMIN || $rider->status !== RiderStatus::APPROVED) {
            throw ValidationException::withMessages([
                'rider' => ['Only administrators can change availability for approved riders.'],
            ]);
        }

        if ($rider->is_available === $isAvailable) {
            return $rider;
        }

        return DB::transaction(function () use ($rider, $admin, $isAvailable) {
            $before = ['is_available' => $rider->is_available];
            $rider->is_available = $isAvailable;
            $rider->save();

            app(AuditLogger::class)->record(
                $admin,
                $isAvailable ? 'rider.marked_available' : 'rider.marked_unavailable',
                $rider,
                $before,
                ['is_available' => $rider->is_available],
            );

            return $rider->fresh(['user']);
        });
    }
}

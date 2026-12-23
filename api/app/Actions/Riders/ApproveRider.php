<?php

namespace App\Actions\Riders;

use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Rider;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveRider
{
    /**
     * Admin approval of a pending rider application.
     *
     * @throws ValidationException
     */
    public function execute(Rider $rider, User $admin): Rider
    {
        if ($rider->status === RiderStatus::APPROVED) {
            throw ValidationException::withMessages([
                'rider' => ['This rider is already approved.'],
            ]);
        }

        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can approve riders.'],
            ]);
        }

        if ($rider->user->email_verified_at === null) {
            throw ValidationException::withMessages([
                'rider' => ['The rider must verify their account email before approval.'],
            ]);
        }

        return DB::transaction(function () use ($rider, $admin) {
            $before = [
                'status' => $rider->status->value,
                'user_role' => $rider->user->role->value,
            ];
            $rider->status = RiderStatus::APPROVED;
            $rider->approved_at = now();
            $rider->approved_by = $admin->id;
            $rider->save();

            // Set user role to rider
            $user = $rider->user;
            $user->role = UserRole::RIDER;
            $user->save();

            app(AuditLogger::class)->record($admin, 'rider.approved', $rider, $before, [
                'status' => $rider->status->value,
                'user_role' => $user->role->value,
                'approved_by' => $admin->id,
            ]);

            return $rider->load(['user', 'approver']);
        });
    }
}

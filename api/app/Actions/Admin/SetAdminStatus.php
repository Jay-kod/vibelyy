<?php

namespace App\Actions\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetAdminStatus
{
    public function execute(User $target, User $actor, UserStatus $status): User
    {
        if ($actor->role !== UserRole::ADMIN || $target->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can manage admin accounts.'],
            ]);
        }

        if ($target->is($actor) && $status === UserStatus::SUSPENDED) {
            throw ValidationException::withMessages([
                'admin' => ['You cannot suspend your own admin account.'],
            ]);
        }

        if ($target->status === UserStatus::SUSPENDED && $status === UserStatus::SUSPENDED) {
            return $target;
        }

        if ($status === UserStatus::SUSPENDED && User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('status', UserStatus::ACTIVE->value)
            ->count() <= 1) {
            throw ValidationException::withMessages([
                'admin' => ['The last active admin cannot be suspended.'],
            ]);
        }

        return DB::transaction(function () use ($target, $actor, $status) {
            if ($target->status === $status) {
                return $target;
            }

            if ($status === UserStatus::SUSPENDED && User::query()
                ->where('role', UserRole::ADMIN->value)
                ->where('status', UserStatus::ACTIVE->value)
                ->lockForUpdate()
                ->pluck('id')
                ->count() <= 1) {
                throw ValidationException::withMessages([
                    'admin' => ['The last active admin cannot be suspended.'],
                ]);
            }

            $before = ['status' => $target->status->value];
            $target->status = $status;
            $target->save();

            app(AuditLogger::class)->record($actor, 'admin.status_changed', $target, $before, [
                'status' => $status->value,
            ]);

            return $target->fresh();
        });
    }
}

<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Events\JobRiderReassigned;
use App\Models\Job;
use App\Models\Rider;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReassignRider
{
    public function execute(Job $job, Rider $rider, User $admin, string $reason): Job
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can reassign a rider.'],
            ]);
        }

        if ($job->status !== JobStatus::RIDER_ASSIGNED) {
            throw ValidationException::withMessages([
                'status' => ['A rider can only be reassigned before pickup.'],
            ]);
        }

        if ($job->rider_id === $rider->user_id) {
            throw ValidationException::withMessages([
                'rider' => ['Select a different rider.'],
            ]);
        }

        if ($rider->status !== RiderStatus::APPROVED || ! $rider->is_available) {
            throw ValidationException::withMessages([
                'rider' => ['Only approved, available riders can be assigned.'],
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['A reassignment reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($job, $rider, $admin, $reason) {
            $job = Job::query()->lockForUpdate()->findOrFail($job->id);
            $rider = Rider::query()->lockForUpdate()->findOrFail($rider->id);

            if ($job->status !== JobStatus::RIDER_ASSIGNED) {
                throw ValidationException::withMessages([
                    'status' => ['A rider can only be reassigned before pickup.'],
                ]);
            }

            if ($job->rider_id === $rider->user_id) {
                throw ValidationException::withMessages([
                    'rider' => ['Select a different rider.'],
                ]);
            }

            if ($rider->status !== RiderStatus::APPROVED || ! $rider->is_available) {
                throw ValidationException::withMessages([
                    'rider' => ['Only approved, available riders can be assigned.'],
                ]);
            }

            $oldRiderId = $job->rider_id;
            $oldRiderName = $oldRiderId
                ? User::query()->whereKey($oldRiderId)->value('name')
                : null;
            $job->rider_id = $rider->user_id;
            $job->save();

            $reasonForNotification = trim($reason);
            if ($job->delivery_pin) {
                $reasonForNotification = str_replace($job->delivery_pin, '[redacted]', $reasonForNotification);
            }
            $reasonForNotification = mb_substr($reasonForNotification, 0, 500);

            app(AuditLogger::class)->record(
                $admin,
                'job.rider_reassigned',
                $job,
                ['rider_id' => $oldRiderId],
                [
                    'rider_id' => $rider->user_id,
                    'reason' => $reasonForNotification,
                ],
            );

            event(new JobRiderReassigned(
                jobId: $job->id,
                reference: $job->reference,
                customerId: $job->customer_id,
                customerName: $job->customer?->name ?? 'Customer',
                previousRiderId: $oldRiderId,
                previousRiderName: $oldRiderName,
                newRiderId: $rider->user_id,
                newRiderName: $rider->user?->name ?? 'Rider',
                actorId: $admin->id,
                actorName: $admin->name,
                reason: $reasonForNotification,
            ));

            return $job->fresh(['rider']);
        });
    }
}

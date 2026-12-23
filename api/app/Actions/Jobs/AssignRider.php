<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\Rider;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignRider
{
    /**
     * Assign an approved rider to a paid job.
     *
     * @throws ValidationException
     */
    public function execute(Job $job, Rider $rider, User $admin, string $reason): Job
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can assign riders.'],
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['An assignment reason is required.'],
            ]);
        }

        // 1. Enforce state machine transition
        if (! $job->status->canTransitionTo(JobStatus::RIDER_ASSIGNED)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot assign rider to job in status '{$job->status->value}'."],
            ]);
        }

        // 2. Rider must be approved
        if ($rider->status !== RiderStatus::APPROVED) {
            throw ValidationException::withMessages([
                'rider' => ['Only approved riders can be assigned to jobs.'],
            ]);
        }

        if (! $rider->is_available) {
            throw ValidationException::withMessages([
                'rider' => ['Only available riders can be assigned to jobs.'],
            ]);
        }

        return DB::transaction(function () use ($job, $rider, $admin, $reason) {
            $job = Job::query()->lockForUpdate()->findOrFail($job->id);
            $rider = Rider::query()->lockForUpdate()->findOrFail($rider->id);

            if (! $job->status->canTransitionTo(JobStatus::RIDER_ASSIGNED)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot assign rider to job in status '{$job->status->value}'."],
                ]);
            }

            if ($rider->status !== RiderStatus::APPROVED || ! $rider->is_available) {
                throw ValidationException::withMessages([
                    'rider' => ['Only approved, available riders can be assigned to jobs.'],
                ]);
            }

            $fromStatus = $job->status;
            $toStatus = JobStatus::RIDER_ASSIGNED;

            $job->rider_id = $rider->user_id;
            $job->status = $toStatus;
            $job->save();

            // Record status history
            JobStatusHistory::create([
                'job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'actor_id' => $admin->id,
                'note' => "Assigned to rider {$rider->user->name} (#{$rider->id}): ".trim($reason),
                'created_at' => now(),
            ]);

            // Fire event
            event(new JobStatusChanged(
                job: $job,
                fromStatus: $fromStatus,
                toStatus: $toStatus,
                actor: $admin,
                note: "Rider assigned: ".trim($reason)
            ));

            app(AuditLogger::class)->record($admin, 'job.rider_assigned', $job, null, [
                'rider_id' => $rider->user_id,
                'reason' => trim($reason),
            ]);

            return $job->load(['rider', 'statusHistory']);
        });
    }
}

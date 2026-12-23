<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelJob
{
    /**
     * Cancel an active job before it is picked up.
     *
     * @throws ValidationException
     */
    public function execute(Job $job, User $actor, ?string $reason = null): Job
    {
        // 1. Enforce state machine transition
        if (! $job->status->canTransitionTo(JobStatus::CANCELLED)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot cancel a job in status '{$job->status->value}'."],
            ]);
        }

        return DB::transaction(function () use ($job, $actor, $reason) {
            $fromStatus = $job->status;
            $toStatus = JobStatus::CANCELLED;

            $job->status = $toStatus;
            $job->cancelled_at = now();
            $job->cancel_reason = $reason;
            $job->save();

            $note = $reason ?: 'Job cancelled by customer';

            // Record status history
            JobStatusHistory::create([
                'job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'actor_id' => $actor->id,
                'note' => $note,
                'created_at' => now(),
            ]);

            // Fire event
            event(new JobStatusChanged(
                job: $job,
                fromStatus: $fromStatus,
                toStatus: $toStatus,
                actor: $actor,
                note: $note
            ));

            return $job->fresh(['statusHistory', 'photos', 'rider', 'depot']);
        });
    }
}

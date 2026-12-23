<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Enums\PhotoType;
use App\Events\JobStatusChanged;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionJobStatus
{
    /**
     * Transition a job to a new status obeying the state machine and business rules.
     *
     * @throws ValidationException
     */
    public function execute(Job $job, JobStatus $toStatus, User $actor, ?string $note = null): Job
    {
        // 1. Enforce state machine transitions
        if (! $job->status->canTransitionTo($toStatus)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot transition job from '{$job->status->value}' to '{$toStatus->value}'."],
            ]);
        }

        // 2. Picked up requires cleared load verification and photo proof (waybill or goods pickup)
        if ($toStatus === JobStatus::PICKED_UP) {
            if ($job->load_approval_status === 'pending') {
                throw ValidationException::withMessages([
                    'load_verification' => ['Customer approval is required for the updated size/weight fee before marking as picked up.'],
                ]);
            }

            if ($job->load_approval_status === 'rejected') {
                throw ValidationException::withMessages([
                    'load_verification' => ['The customer declined the revised load fee. Cancel or fail pickup instead.'],
                ]);
            }

            $hasPickupPhoto = $job->photos()
                ->whereIn('type', [PhotoType::GOODS_PICKUP->value, PhotoType::WAYBILL->value])
                ->exists();

            if (! $hasPickupPhoto) {
                throw ValidationException::withMessages([
                    'photos' => ['At least one photo of the goods or waybill must be uploaded before marking as picked up.'],
                ]);
            }
        }

        // 3. Failure statuses require an explanatory note
        if (in_array($toStatus, [JobStatus::FAILED_PICKUP, JobStatus::FAILED_DELIVERY], true)) {
            if (empty(trim($note ?? ''))) {
                throw ValidationException::withMessages([
                    'note' => ['A failure reason must be provided.'],
                ]);
            }
        }

        return DB::transaction(function () use ($job, $toStatus, $actor, $note) {
            $fromStatus = $job->status;

            $job->status = $toStatus;

            if ($toStatus === JobStatus::DELIVERED) {
                $job->delivered_at = now();
            }

            $job->save();

            // Record status history
            JobStatusHistory::create([
                'job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'actor_id' => $actor->id,
                'note' => $note,
                'created_at' => now(),
            ]);

            // Fire status changed event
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

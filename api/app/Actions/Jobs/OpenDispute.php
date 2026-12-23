<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Dispute;
use App\Models\Job;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenDispute
{
    public function __construct(
        protected TransitionJobStatus $transitionJobStatus,
    ) {}

    public function execute(Job $job, User $admin, string $reason): Dispute
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can open disputes.'],
            ]);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => ['A dispute reason is required.'],
            ]);
        }

        if (! $job->status->canTransitionTo(JobStatus::DISPUTED)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot open a dispute for a job in status '{$job->status->value}'."],
            ]);
        }

        if ($job->disputes()->where('status', 'open')->exists()) {
            throw ValidationException::withMessages([
                'dispute' => ['This job already has an open dispute.'],
            ]);
        }

        return DB::transaction(function () use ($job, $admin, $reason) {
            $job = Job::query()->lockForUpdate()->findOrFail($job->id);

            if (! $job->status->canTransitionTo(JobStatus::DISPUTED)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot open a dispute for a job in status '{$job->status->value}'."],
                ]);
            }

            if ($job->disputes()->where('status', 'open')->exists()) {
                throw ValidationException::withMessages([
                    'dispute' => ['This job already has an open dispute.'],
                ]);
            }

            $dispute = $job->disputes()->create([
                'opened_by' => $admin->id,
                'reason' => $reason,
                'status' => 'open',
            ]);

            $this->transitionJobStatus->execute(
                $job,
                JobStatus::DISPUTED,
                $admin,
                "Dispute opened: {$reason}",
            );

            app(AuditLogger::class)->record($admin, 'dispute.opened', $dispute, null, [
                'job_id' => $job->id,
                'reason' => $reason,
                'status' => 'open',
            ]);

            return $dispute->load('job', 'opener');
        });
    }
}

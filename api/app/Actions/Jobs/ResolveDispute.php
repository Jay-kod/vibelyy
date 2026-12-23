<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Dispute;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResolveDispute
{
    public function execute(Dispute $dispute, User $admin, string $note, ?JobStatus $jobOutcome = null): Dispute
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can resolve disputes.'],
            ]);
        }

        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages([
                'note' => ['A resolution note is required.'],
            ]);
        }

        if ($dispute->status !== 'open') {
            throw ValidationException::withMessages([
                'dispute' => ['This dispute is already resolved.'],
            ]);
        }

        if ($jobOutcome !== null && ! in_array($jobOutcome, [JobStatus::COMPLETED, JobStatus::CANCELLED], true)) {
            throw ValidationException::withMessages([
                'job_outcome' => ['Dispute job outcome must be completed or cancelled.'],
            ]);
        }

        $resolved = DB::transaction(function () use ($dispute, $admin, $note, $jobOutcome) {
            $dispute->loadMissing('job');

            if ($jobOutcome !== null) {
                $job = $dispute->job;
                if (! $job || $job->status !== JobStatus::DISPUTED) {
                    throw ValidationException::withMessages([
                        'status' => ['Job outcome can only be applied when the job is currently disputed.'],
                    ]);
                }

                app(TransitionJobStatus::class)->execute(
                    $job,
                    $jobOutcome,
                    $admin,
                    "Dispute resolved ({$jobOutcome->value}): {$note}",
                );
            }

            $dispute->status = 'resolved';
            $dispute->resolution_note = $note;
            $dispute->resolved_by = $admin->id;
            $dispute->resolved_at = now();
            $dispute->save();

            $after = ['status' => 'resolved', 'resolution_note' => $note];
            if ($jobOutcome !== null) {
                $after['job_outcome'] = $jobOutcome->value;
            }

            app(AuditLogger::class)->record(
                $admin,
                'dispute.resolved',
                $dispute,
                ['status' => 'open'],
                $after,
            );

            return $dispute->fresh(['job', 'resolver']);
        });

        $customer = $resolved->job?->customer;
        if ($customer) {
            app(NotificationService::class)->sendCustomerNotification(
                user: $customer,
                title: 'Dispute update',
                body: 'Your delivery dispute has been reviewed. Open the delivery for the outcome.',
                data: ['job_id' => (string) $resolved->job_id],
            );
        }

        return $resolved;
    }
}

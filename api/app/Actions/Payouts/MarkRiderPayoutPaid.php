<?php

namespace App\Actions\Payouts;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\RiderPayout;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkRiderPayoutPaid
{
    public function execute(Job $job, User $admin, string $reference): RiderPayout
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can record rider payouts.'],
            ]);
        }

        if ($job->status !== JobStatus::COMPLETED || $job->rider_id === null || $job->rider_earning_kobo <= 0) {
            throw ValidationException::withMessages([
                'job' => ['A payout requires a completed job with a rider and an earned amount.'],
            ]);
        }

        $reference = trim($reference);
        if ($reference === '') {
            throw ValidationException::withMessages([
                'reference' => ['A payout reference is required.'],
            ]);
        }

        return DB::transaction(function () use ($job, $admin, $reference) {
            $payout = RiderPayout::query()->firstOrNew(['job_id' => $job->id]);
            if ($payout->exists && $payout->status === 'paid') {
                throw ValidationException::withMessages([
                    'payout' => ['This job has already been paid out.'],
                ]);
            }

            $before = $payout->exists ? [
                'status' => $payout->status,
                'amount_kobo' => $payout->amount_kobo,
            ] : null;

            $payout->rider_id = $job->rider_id;
            $payout->amount_kobo = $job->rider_earning_kobo;
            $payout->status = 'paid';
            $payout->paid_at = now();
            $payout->paid_by = $admin->id;
            $payout->note = $reference;
            $payout->save();

            app(AuditLogger::class)->record(
                $admin,
                'payout.paid',
                $payout,
                $before,
                [
                    'status' => 'paid',
                    'amount_kobo' => $payout->amount_kobo,
                    'reference' => $reference,
                    'job_id' => $job->id,
                ],
            );

            return $payout->load(['job', 'rider', 'paidByUser']);
        });
    }
}

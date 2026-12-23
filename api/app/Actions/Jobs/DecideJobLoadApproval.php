<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Enums\PriceLineType;
use App\Models\Job;
use App\Models\JobPriceLine;
use App\Models\JobStatusHistory;
use App\Models\Setting;
use App\Models\SizeTier;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DecideJobLoadApproval
{
    public function __construct(
        protected CancelJob $cancelJob,
    ) {}

    public function execute(
        Job $job,
        User $customer,
        string $decision,
        ?string $reason = null,
    ): Job {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages([
                'decision' => ['Decision must be either approve or reject.'],
            ]);
        }

        $updatedJob = DB::transaction(function () use ($job, $customer, $decision, $reason): Job {
            $lockedJob = Job::query()->lockForUpdate()->findOrFail($job->id);

            if ($lockedJob->status !== JobStatus::AT_DEPOT || $lockedJob->load_approval_status !== 'pending') {
                throw ValidationException::withMessages([
                    'load_verification' => ['There is no pending load fee adjustment to decide for this job.'],
                ]);
            }

            if ($decision === 'approve') {
                $verifiedTier = SizeTier::query()->findOrFail($lockedJob->verified_size_tier_id);
                $deltaKobo = (int) $lockedJob->load_adjustment_kobo;
                $newTotalKobo = max(0, (int) $lockedJob->total_kobo + $deltaKobo);
                $commissionPercent = (int) Setting::get('commission_percent', 20);
                $commissionKobo = (int) round(($newTotalKobo * $commissionPercent) / 100);
                $riderEarningKobo = $newTotalKobo - $commissionKobo;

                $lockedJob->forceFill([
                    'size_tier_id' => $verifiedTier->id,
                    'subtotal_kobo' => max(0, (int) $lockedJob->subtotal_kobo + $deltaKobo),
                    'total_kobo' => $newTotalKobo,
                    'commission_kobo' => $commissionKobo,
                    'rider_earning_kobo' => $riderEarningKobo,
                    'load_approval_status' => 'approved',
                    'load_approval_decided_at' => now(),
                ])->save();

                JobPriceLine::create([
                    'job_id' => $lockedJob->id,
                    'type' => $deltaKobo >= 0 ? PriceLineType::SIZE->value : PriceLineType::DISCOUNT->value,
                    'label' => 'Verified Size Adjustment ('.ucfirst($verifiedTier->name).')',
                    'amount_kobo' => $deltaKobo,
                ]);

                $formattedDelta = ($deltaKobo >= 0 ? '+' : '').'NGN '.number_format($deltaKobo / 100, 2);
                JobStatusHistory::create([
                    'job_id' => $lockedJob->id,
                    'from_status' => JobStatus::AT_DEPOT,
                    'to_status' => JobStatus::AT_DEPOT,
                    'actor_id' => $customer->id,
                    'note' => "Customer approved revised size fee ({$formattedDelta}). Pickup cleared.",
                    'created_at' => now(),
                ]);

                return $lockedJob;
            }

            $lockedJob->forceFill([
                'load_approval_status' => 'rejected',
                'load_approval_decided_at' => now(),
            ])->save();

            $cancelReason = trim((string) $reason) ?: 'Customer declined revised load size/weight fee.';

            return $this->cancelJob->execute($lockedJob, $customer, $cancelReason);
        });

        $updatedJob->loadMissing(['rider']);
        $notifications = app(NotificationService::class);
        $title = $decision === 'approve'
            ? "Updated fee approved: {$updatedJob->reference}"
            : "Updated fee declined: {$updatedJob->reference}";
        $body = $decision === 'approve'
            ? 'The customer approved the revised delivery fee. You can proceed with pickup.'
            : 'The customer declined the revised delivery fee and cancelled the job.';

        if ($updatedJob->rider) {
            $notifications->sendCustomerNotification(
                user: $updatedJob->rider,
                title: $title,
                body: $body,
                data: [
                    'event' => 'load_approval_decided',
                    'job_id' => (string) $updatedJob->id,
                    'reference' => $updatedJob->reference,
                    'decision' => $decision,
                ],
            );
        }

        $notifications->sendOperationsNotification(
            title: $title,
            body: $body,
            data: [
                'event' => 'load_approval_decided',
                'job_id' => (string) $updatedJob->id,
                'reference' => $updatedJob->reference,
                'decision' => $decision,
            ],
        );

        return $updatedJob->fresh([
            'depot',
            'sizeTier',
            'verifiedSizeTier',
            'speedTier',
            'priceLines',
            'statusHistory.actor',
            'photos',
            'customer',
            'rider',
        ]);
    }
}

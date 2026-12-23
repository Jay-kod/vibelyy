<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\SizeTier;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerifyJobLoad
{
    public function execute(
        Job $job,
        User $actor,
        SizeTier $verifiedSizeTier,
        ?float $verifiedWeightKg = null,
        ?string $note = null,
    ): Job {
        $needsApproval = false;
        $deltaKobo = 0;

        $updatedJob = DB::transaction(function () use (
            $job,
            $actor,
            $verifiedSizeTier,
            $verifiedWeightKg,
            $note,
            &$needsApproval,
            &$deltaKobo,
        ): Job {
            $lockedJob = Job::query()->lockForUpdate()->findOrFail($job->id);

            if ($lockedJob->status !== JobStatus::AT_DEPOT) {
                throw ValidationException::withMessages([
                    'status' => ["Physical load can only be verified when job is 'at_depot', currently '{$lockedJob->status->value}'."],
                ]);
            }

            if (! $verifiedSizeTier->is_active) {
                throw ValidationException::withMessages([
                    'verified_size_tier_id' => ['Select an active size tier for load verification.'],
                ]);
            }

            $lockedJob->loadMissing('sizeTier');
            $quotedFee = (int) ($lockedJob->sizeTier?->fee_kobo ?? 0);
            $deltaKobo = (int) $verifiedSizeTier->fee_kobo - $quotedFee;
            $needsApproval = $deltaKobo !== 0;

            $cleanNote = trim((string) $note);
            $lockedJob->forceFill([
                'verified_size_tier_id' => $verifiedSizeTier->id,
                'verified_weight_kg' => $verifiedWeightKg,
                'load_adjustment_kobo' => $deltaKobo,
                'load_verification_note' => $cleanNote !== '' ? $cleanNote : null,
                'load_verified_by' => $actor->id,
                'load_verified_at' => now(),
                'load_approval_status' => $needsApproval ? 'pending' : 'not_required',
                'load_approval_decided_at' => $needsApproval ? null : now(),
            ])->save();

            $weightText = $verifiedWeightKg !== null ? ', '.number_format($verifiedWeightKg, 2).' kg' : '';
            $deltaText = $needsApproval
                ? ' (fee change '.($deltaKobo > 0 ? '+' : '').'NGN '.number_format($deltaKobo / 100, 2).', customer approval required)'
                : ' (matches quoted fee)';

            JobStatusHistory::create([
                'job_id' => $lockedJob->id,
                'from_status' => JobStatus::AT_DEPOT,
                'to_status' => JobStatus::AT_DEPOT,
                'actor_id' => $actor->id,
                'note' => 'Load verified as '.ucfirst($verifiedSizeTier->name).$weightText.$deltaText.($cleanNote !== '' ? ". Note: {$cleanNote}" : ''),
                'created_at' => now(),
            ]);

            return $lockedJob;
        });

        $updatedJob->loadMissing(['customer', 'rider']);

        if ($needsApproval) {
            $notifications = app(NotificationService::class);
            $proposedTotal = max(0, (int) $updatedJob->total_kobo + $deltaKobo);
            $formattedProposed = 'NGN '.number_format($proposedTotal / 100, 2);

            if ($updatedJob->customer) {
                $notifications->sendCustomerNotification(
                    user: $updatedJob->customer,
                    title: 'Delivery fee update requires approval',
                    body: "Your rider verified a different package size for {$updatedJob->reference}. Review the updated total ({$formattedProposed}) to approve pickup or cancel.",
                    data: [
                        'event' => 'load_approval_required',
                        'job_id' => (string) $updatedJob->id,
                        'reference' => $updatedJob->reference,
                    ],
                );
            }

            $notifications->sendOperationsNotification(
                title: "Load verification adjustment: {$updatedJob->reference}",
                body: "Rider verified {$verifiedSizeTier->name} for {$updatedJob->reference}. Awaiting customer approval for revised total {$formattedProposed}.",
                data: [
                    'event' => 'load_approval_required',
                    'job_id' => (string) $updatedJob->id,
                    'reference' => $updatedJob->reference,
                    'adjustment_kobo' => $deltaKobo,
                ],
            );
        }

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

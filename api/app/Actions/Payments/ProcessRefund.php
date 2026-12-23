<?php

namespace App\Actions\Payments;

use App\Actions\Jobs\TransitionJobStatus;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\Refund;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\PaystackService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcessRefund
{
    public function __construct(
        protected TransitionJobStatus $transitionJobStatus
    ) {}

    /**
     * Process an admin refund for a paid, failed, or cancelled delivery job.
     *
     * @throws ValidationException
     */
    public function execute(
        Job $job,
        User $admin,
        string $reason,
        ?int $amountKobo = null,
        bool $viaPaystack = false,
    ): Refund {
        // 1. Must be executed by an Admin
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can process refunds.'],
            ]);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => ['A refund reason is required.'],
            ]);
        }

        return DB::transaction(function () use ($job, $admin, $reason, $amountKobo, $viaPaystack) {
            $lockedJob = Job::query()->lockForUpdate()->findOrFail($job->id);

            // 2. Job state must allow transition to REFUNDED
            if (! $lockedJob->status->canTransitionTo(JobStatus::REFUNDED)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot process a refund for a job in status '{$lockedJob->status->value}'."],
                ]);
            }

            // 3. Locate successful payment
            $payment = $lockedJob->payments()
                ->where('status', PaymentStatus::SUCCESS)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                throw ValidationException::withMessages([
                    'payment' => ['Cannot refund a job that has no confirmed successful payment.'],
                ]);
            }

            // 4. Validate refund amount including any prior processed refunds
            $refundAmount = $amountKobo ?? $payment->amount_kobo;
            $alreadyRefunded = (int) Refund::query()
                ->where('payment_id', $payment->id)
                ->where('status', 'processed')
                ->sum('amount_kobo');
            $remainingRefundable = $payment->amount_kobo - $alreadyRefunded;

            if ($refundAmount <= 0 || $refundAmount > $remainingRefundable) {
                throw ValidationException::withMessages([
                    'amount' => ['Refund amount must be between 1 kobo and the remaining refundable payment amount.'],
                ]);
            }

            $providerReference = $payment->reference;
            if ($viaPaystack) {
                $paystackRefund = app(PaystackService::class)->createRefund(
                    transactionReference: $payment->reference,
                    amountKobo: $refundAmount,
                    reason: $reason,
                );
                $providerReference = $paystackRefund['reference'] ?? $payment->reference;
            }

            $refund = Refund::create([
                'job_id' => $lockedJob->id,
                'payment_id' => $payment->id,
                'amount_kobo' => $refundAmount,
                'reason' => $reason,
                'status' => 'processed',
                'provider_reference' => $providerReference,
                'created_by' => $admin->id,
            ]);

            app(AuditLogger::class)->record($admin, 'refund.processed', $refund, null, [
                'job_id' => $lockedJob->id,
                'payment_id' => $payment->id,
                'amount_kobo' => $refundAmount,
                'reason' => $reason,
                'status' => 'processed',
                'via_paystack' => $viaPaystack,
                'provider_reference' => $providerReference,
            ]);

            if (($alreadyRefunded + $refundAmount) >= $payment->amount_kobo) {
                $payment->status = PaymentStatus::REFUNDED;
                $payment->save();
            }

            $formattedNgn = number_format($refundAmount / 100, 2);
            $this->transitionJobStatus->execute(
                job: $lockedJob,
                toStatus: JobStatus::REFUNDED,
                actor: $admin,
                note: "Refund of NGN {$formattedNgn} processed: {$reason}"
            );

            return $refund->load(['job', 'payment', 'creator']);
        });
    }
}

<?php

namespace App\Actions\Payments;

use App\Actions\Jobs\TransitionJobStatus;
use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

class ProcessPaystackCharge
{
    public function __construct(
        protected TransitionJobStatus $transitionJobStatus
    ) {}

    /**
     * @return array{status: string, message: string}
     */
    public function execute(array $data): array
    {
        $reference = $data['reference'] ?? null;
        if (! is_string($reference) || $reference === '') {
            return [
                'status' => 'ignored',
                'message' => 'Payment reference is missing.',
            ];
        }

        $latePaymentAlert = null;

        $result = DB::transaction(function () use ($data, $reference, &$latePaymentAlert): array {
            $payment = Payment::query()->where('reference', $reference)->lockForUpdate()->first();

            if (! $payment) {
                return [
                    'status' => 'ignored',
                    'message' => "Payment reference '{$reference}' not found.",
                ];
            }

            if ($payment->status === PaymentStatus::SUCCESS) {
                return [
                    'status' => 'duplicate',
                    'message' => 'Payment already processed.',
                ];
            }

            if (isset($data['currency']) && strtoupper((string) $data['currency']) !== strtoupper((string) $payment->currency)) {
                $payment->status = PaymentStatus::FAILED;
                $payment->save();

                return [
                    'status' => 'currency_mismatch',
                    'message' => 'Paid currency does not match expected currency.',
                ];
            }

            $paidAmount = (int) ($data['amount'] ?? 0);
            if ($paidAmount < $payment->amount_kobo) {
                $payment->status = PaymentStatus::FAILED;
                $payment->save();

                return [
                    'status' => 'underpaid',
                    'message' => 'Paid amount is less than expected.',
                ];
            }

            $payment->status = PaymentStatus::SUCCESS;
            $payment->paid_at = now();
            $payment->channel = $data['channel'] ?? 'card';
            $payment->save();

            $job = $payment->job;
            if ($job && $job->status === JobStatus::AWAITING_PAYMENT) {
                $this->transitionJobStatus->execute(
                    job: $job,
                    toStatus: JobStatus::PAID,
                    actor: $payment->user,
                    note: "Payment confirmed via Paystack ({$reference})"
                );

                return [
                    'status' => 'success',
                    'message' => 'Payment processed and job updated to paid.',
                ];
            }

            if ($job && $job->status !== JobStatus::AWAITING_PAYMENT) {
                $latePaymentAlert = [
                    'job_id' => (string) $job->id,
                    'job_reference' => $job->reference,
                    'job_status' => $job->status->value,
                    'payment_reference' => $reference,
                ];

                return [
                    'status' => 'late_payment',
                    'message' => 'Payment succeeded after job was no longer awaiting payment. Operations notified.',
                ];
            }

            return [
                'status' => 'success',
                'message' => 'Payment processed and job updated to paid.',
            ];
        });

        if ($latePaymentAlert !== null) {
            app(NotificationService::class)->sendOperationsNotification(
                'Late payment received',
                "Payment {$latePaymentAlert['payment_reference']} succeeded for job {$latePaymentAlert['job_reference']}, which is currently '{$latePaymentAlert['job_status']}'. Review for refund or restoration.",
                [
                    'job_id' => $latePaymentAlert['job_id'],
                    'payment_reference' => $latePaymentAlert['payment_reference'],
                ],
            );
        }

        return $result;
    }
}

<?php

namespace App\Actions\Payments;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Models\Job;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaystackService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InitializePayment
{
    public function __construct(
        protected PaystackService $paystack
    ) {}

    /**
     * Initialize payment for an awaiting_payment job.
     *
     * @return array{payment: Payment, authorization_url: string, access_code: string, reference: string}
     * @throws ValidationException
     */
    public function execute(Job $job, User $customer): array
    {
        if ($job->status !== JobStatus::AWAITING_PAYMENT) {
            throw ValidationException::withMessages([
                'status' => ["Job cannot be paid for because it is in status '{$job->status->value}'."],
            ]);
        }

        $reference = 'PKP-' . date('Ymd') . '-' . strtoupper(Str::random(10));

        $payment = new Payment([
            'job_id' => $job->id,
            'user_id' => $customer->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount_kobo' => $job->total_kobo,
            'currency' => 'NGN',
        ]);
        $payment->status = PaymentStatus::INITIALIZED;
        $payment->save();

        try {
            $paystackData = $this->paystack->initializeTransaction($job, $customer, $reference);
        } catch (ValidationException $exception) {
            $payment->status = PaymentStatus::FAILED;
            $payment->save();

            throw $exception;
        }

        return [
            'payment' => $payment,
            'authorization_url' => $paystackData['authorization_url'],
            'access_code' => $paystackData['access_code'],
            'reference' => $reference,
        ];
    }
}

<?php

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Services\PaystackService;
use Illuminate\Validation\ValidationException;

class VerifyPaystackCallback
{
    public function __construct(
        protected PaystackService $paystack,
        protected ProcessPaystackCharge $processPaystackCharge
    ) {}

    /**
     * @return array{status: string, job_id: int|null}
     */
    public function execute(string $reference): array
    {
        $payment = Payment::query()->where('reference', $reference)->first();
        if (! $payment) {
            throw ValidationException::withMessages([
                'reference' => ['This payment reference was not found.'],
            ]);
        }

        $verified = $this->paystack->verifyTransaction($reference);
        $data = $verified['data'] ?? null;

        if (! is_array($data) || ($data['reference'] ?? null) !== $reference) {
            throw ValidationException::withMessages([
                'reference' => ['The verified payment reference did not match this callback.'],
            ]);
        }

        if (($data['status'] ?? null) !== 'success') {
            return [
                'status' => 'pending',
                'job_id' => $payment->job_id,
            ];
        }

        $result = $this->processPaystackCharge->execute($data);

        return [
            'status' => $result['status'],
            'job_id' => $payment->job_id,
        ];
    }
}

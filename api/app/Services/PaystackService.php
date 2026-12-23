<?php

namespace App\Services;

use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PaystackService
{
    protected string $secretKey;

    protected string $baseUrl;

    protected string $callbackUrl;

    public function __construct(IntegrationCredentialService $credentials)
    {
        $this->secretKey = (string) $credentials->paystackSecretKey();
        $this->baseUrl = rtrim((string) config('paystack.payment_url', 'https://api.paystack.co'), '/');
        $this->callbackUrl = (string) config('paystack.callback_url');
    }

    /**
     * Initialize a Paystack transaction for a job.
     *
     * @return array{authorization_url: string, access_code: string, reference: string}
     *
     * @throws ValidationException
     */
    public function initializeTransaction(Job $job, User $customer, string $reference): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->post("{$this->baseUrl}/transaction/initialize", [
                'email' => $this->paymentEmail($customer),
                'amount' => $job->total_kobo,
                'reference' => $reference,
                'callback_url' => $this->callbackUrl,
                'metadata' => [
                    'job_id' => $job->id,
                    'job_reference' => $job->reference,
                    'customer_id' => $customer->id,
                ],
            ]);

        if (! $response->successful() || ! ($response->json('status') === true)) {
            $errorMessage = $response->json('message') ?? 'Could not initialize payment with Paystack.';

            throw ValidationException::withMessages([
                'payment' => [$errorMessage],
            ]);
        }

        $data = $response->json('data');

        return [
            'authorization_url' => $data['authorization_url'],
            'access_code' => $data['access_code'],
            'reference' => $data['reference'] ?? $reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyTransaction(string $reference): array
    {
        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->get("{$this->baseUrl}/transaction/verify/".rawurlencode($reference));

        if (! $response->successful() || $response->json('status') !== true) {
            throw ValidationException::withMessages([
                'payment' => [$response->json('message') ?? 'Could not verify payment with Paystack.'],
            ]);
        }

        return $response->json();
    }

    private function paymentEmail(User $customer): string
    {
        $email = $customer->email;
        if (app()->environment('local') && $email === config('pikit.test_customer.email')) {
            $email = trim((string) config('pikit.test_customer.payment_email'));

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw ValidationException::withMessages([
                    'payment' => ['Set PIKIT_TEST_CUSTOMER_PAYMENT_EMAIL in api/.env to a valid email before testing Paystack with the local test customer.'],
                ]);
            }

            return $email;
        }

        $email = trim($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages([
                'payment' => ['Your account email is not valid for payment. Sign in with a valid Google email address.'],
            ]);
        }

        return $email;
    }

    /**
     * Issue a refund via Paystack for a previously settled transaction.
     *
     * @return array{reference: string|null, status: string, raw: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function createRefund(string $transactionReference, ?int $amountKobo = null, ?string $reason = null): array
    {
        $payload = ['transaction' => $transactionReference];
        if ($amountKobo !== null) {
            $payload['amount'] = $amountKobo;
        }
        if ($reason !== null && trim($reason) !== '') {
            $payload['merchant_note'] = trim($reason);
        }

        $response = Http::withToken($this->secretKey)
            ->acceptJson()
            ->post("{$this->baseUrl}/refund", $payload);

        if (! $response->successful() || $response->json('status') !== true) {
            throw ValidationException::withMessages([
                'refund' => [$response->json('message') ?? 'Could not issue refund via Paystack.'],
            ]);
        }

        $data = $response->json('data') ?? [];

        return [
            'reference' => isset($data['id']) ? 'paystack_refund_'.$data['id'] : ($data['transaction_reference'] ?? $transactionReference),
            'status' => (string) ($data['status'] ?? 'pending'),
            'raw' => is_array($data) ? $data : [],
        ];
    }

    /**
     * Verify HMAC SHA512 signature of incoming webhook.
     */
    public function verifySignature(string $rawPayload, ?string $signature): bool
    {
        if (empty($signature) || empty($this->secretKey)) {
            return false;
        }

        $expected = hash_hmac('sha512', $rawPayload, $this->secretKey);

        return hash_equals($expected, $signature);
    }
}

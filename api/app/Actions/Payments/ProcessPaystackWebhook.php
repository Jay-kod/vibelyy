<?php

namespace App\Actions\Payments;

use App\Models\WebhookEvent;
use App\Services\PaystackService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

class ProcessPaystackWebhook
{
    public function __construct(
        protected PaystackService $paystack,
        protected ProcessPaystackCharge $processPaystackCharge
    ) {}

    /**
     * Verify signature, ensure idempotency, and process incoming Paystack webhook.
     *
     * @return array{status: string, message: string}
     */
    public function execute(array $payload, string $rawPayload, ?string $signature): array
    {
        // 1. Verify HMAC SHA512 signature
        if (! $this->paystack->verifySignature($rawPayload, $signature)) {
            abort(400, 'Invalid webhook signature');
        }

        $event = $payload['event'] ?? null;
        $data = $payload['data'] ?? [];
        $reference = $data['reference'] ?? null;

        // 2. Idempotency check via WebhookEvent (persist durably with processed_at = null first)
        $eventKey = 'paystack_'.$event.'_'.($data['id'] ?? $reference ?? md5($rawPayload));

        try {
            $webhookEvent = WebhookEvent::create([
                'provider' => 'paystack',
                'event_key' => $eventKey,
                'payload' => $payload,
                'processed_at' => null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return [
                'status' => 'duplicate',
                'message' => 'Event already processed',
            ];
        } catch (QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? null;
            if (in_array($sqlState, ['23000', '23505'], true)) {
                return [
                    'status' => 'duplicate',
                    'message' => 'Event already processed',
                ];
            }

            throw $exception;
        }

        // 3. Process successful charge (failures leave processed_at = null for admin visibility)
        if ($event === 'charge.success' && $reference) {
            $result = $this->processPaystackCharge->execute($data);
        } else {
            $result = [
                'status' => 'ignored',
                'message' => "Event '{$event}' acknowledged.",
            ];
        }

        $webhookEvent->forceFill(['processed_at' => now()])->save();

        return $result;
    }
}

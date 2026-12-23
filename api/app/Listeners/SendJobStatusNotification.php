<?php

namespace App\Listeners;

use App\Enums\JobStatus;
use App\Events\JobStatusChanged;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendJobStatusNotification implements ShouldQueue
{
    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public bool $afterCommit = true;

    public function __construct(
        protected NotificationService $notificationService
    ) {}

    /**
     * Notify the affected customer, rider, and operations team about a job status change.
     */
    public function handle(JobStatusChanged $event): void
    {
        $job = $event->job->loadMissing(['customer', 'rider', 'depot']);
        $customer = $job->customer;

        $importantStatuses = [
            JobStatus::AWAITING_PAYMENT,
            JobStatus::PAID,
            JobStatus::FAILED_PICKUP,
            JobStatus::FAILED_DELIVERY,
            JobStatus::DISPUTED,
            JobStatus::CANCELLED,
            JobStatus::REFUNDED,
            JobStatus::COMPLETED,
        ];

        $notifyCustomer = $customer && (
            ($customer->notification_preferences['delivery_updates'] ?? true) === true
            || in_array($event->toStatus, $importantStatuses, true)
        );

        $message = $notifyCustomer
            ? $this->notificationService->buildStatusMessage($job, $event->toStatus, false)
            : null;
        $reason = trim((string) $event->note);
        if ($job->delivery_pin) {
            $reason = str_replace($job->delivery_pin, '[redacted]', $reason);
        }
        $reason = mb_substr($reason, 0, 500);
        $actorName = $event->actor?->name ?? 'Pikit system';
        $statusLabel = str_replace('_', ' ', $event->toStatus->value);
        $fromStatus = $event->fromStatus?->value;
        $operationsData = [
            'event' => 'job_status_changed',
            'job_id' => (string) $job->id,
            'reference' => $job->reference,
            'status' => $event->toStatus->value,
            'from_status' => $fromStatus,
            'actor_id' => $event->actor?->id,
            'actor_name' => $actorName,
            'reason' => $reason,
        ];

        $this->notificationService->sendOperationsNotification(
            title: "Delivery {$job->reference}: {$statusLabel}",
            body: $reason !== ''
                ? "{$actorName} changed the status to {$statusLabel}. Reason: {$reason}"
                : "{$actorName} changed the status to {$statusLabel}.",
            data: $operationsData,
        );

        if ($notifyCustomer && $customer && $message) {
            $data = [
                'event' => 'job_status_changed',
                'job_id' => (string) $job->id,
                'reference' => $job->reference,
                'status' => $event->toStatus->value,
            ];
            $this->notificationService->sendCustomerNotification(
                user: $customer,
                title: $message['title'],
                body: $message['body'],
                data: $data,
            );
        }

        if ($job->rider) {
            $this->notificationService->sendCustomerNotification(
                user: $job->rider,
                title: "Delivery {$job->reference} updated",
                body: "The delivery status changed to {$statusLabel}.",
                data: [
                    'event' => 'job_status_changed',
                    'job_id' => (string) $job->id,
                    'reference' => $job->reference,
                    'status' => $event->toStatus->value,
                ],
            );
        }
    }

    public function failed(JobStatusChanged $event, Throwable $exception): void
    {
        Log::error('Job status notifications exhausted their retries.', [
            'job_id' => $event->job->getKey(),
            'status' => $event->toStatus->value,
            'exception' => $exception->getMessage(),
        ]);
    }
}

<?php

namespace App\Listeners;

use App\Events\JobRiderReassigned;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendJobRiderReassignedNotification implements ShouldQueue
{
    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public bool $afterCommit = true;

    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function handle(JobRiderReassigned $event): void
    {
        $data = [
            'event' => 'job_rider_reassigned',
            'job_id' => (string) $event->jobId,
            'reference' => $event->reference,
            'actor_id' => (string) $event->actorId,
            'actor_name' => $event->actorName,
            'reason' => $event->reason,
        ];

        $this->notificationService->sendOperationsNotification(
            title: "Rider reassigned: {$event->reference}",
            body: "{$event->actorName} reassigned the delivery from "
                .($event->previousRiderName ?? 'the previous rider')
                ." to {$event->newRiderName}. Reason: {$event->reason}",
            data: $data,
        );

        $customer = User::query()->find($event->customerId);
        if ($customer) {
            $this->notificationService->sendCustomerNotification(
                $customer,
                "Rider updated for {$event->reference}",
                "{$event->newRiderName} is now assigned to your delivery.",
                [
                    'event' => 'job_rider_reassigned',
                    'job_id' => (string) $event->jobId,
                    'reference' => $event->reference,
                ],
            );
        }

        $riderIds = array_values(array_unique(array_filter([
            $event->previousRiderId,
            $event->newRiderId,
        ])));

        foreach (User::query()->whereKey($riderIds)->get() as $rider) {
            $isNewRider = $rider->id === $event->newRiderId;
            $this->notificationService->sendCustomerNotification(
                user: $rider,
                title: $isNewRider ? "Delivery assigned: {$event->reference}" : "Delivery reassigned: {$event->reference}",
                body: $isNewRider
                    ? 'You are now assigned to this delivery.'
                    : 'This delivery has been reassigned to another rider.',
                data: $data,
            );
        }
    }

    public function failed(JobRiderReassigned $event, Throwable $exception): void
    {
        Log::error('Rider reassignment notifications exhausted their retries.', [
            'job_id' => $event->jobId,
            'exception' => $exception->getMessage(),
        ]);
    }
}

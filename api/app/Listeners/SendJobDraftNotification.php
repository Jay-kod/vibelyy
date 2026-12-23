<?php

namespace App\Listeners;

use App\Events\JobDraftChanged;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendJobDraftNotification implements ShouldQueue
{
    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public bool $afterCommit = true;

    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function handle(JobDraftChanged $event): void
    {
        $created = $event->change === 'created';
        $title = $created ? 'Request draft started' : 'Request draft deleted';
        $action = $created ? 'started a delivery request draft' : 'deleted a delivery request draft';
        $data = [
            'event' => "job_draft_{$event->change}",
            'draft_id' => (string) $event->draftId,
            'customer_id' => (string) $event->customerId,
            'actor_id' => (string) $event->customerId,
            'actor_name' => $event->customerName,
            'reason' => null,
        ];

        $this->notificationService->sendOperationsNotification(
            title: $title,
            body: "{$event->customerName} {$action}.",
            data: $data,
        );

        $customer = User::query()->find($event->customerId);
        if ($customer) {
            $this->notificationService->sendInAppNotification(
                $customer,
                $created ? 'Request saved as a draft' : 'Request draft deleted',
                $created
                    ? 'Your delivery request is saved. You can continue it later.'
                    : 'Your saved delivery request has been deleted.',
                $data,
            );
        }
    }

    public function failed(JobDraftChanged $event, Throwable $exception): void
    {
        Log::error('Request draft notifications exhausted their retries.', [
            'draft_id' => $event->draftId,
            'change' => $event->change,
            'exception' => $exception->getMessage(),
        ]);
    }
}

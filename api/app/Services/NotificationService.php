<?php

namespace App\Services;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Jobs\SendCustomerPushNotification;
use App\Models\Job;
use App\Models\User;
use App\Notifications\CustomerAppNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    public function __construct(
        private readonly AppContentService $appContent,
        private readonly FirebaseConfiguration $firebaseConfiguration,
    ) {}

    /**
     * Build customer notification title and body for a status transition.
     *
     * @return array{title: string, body: string}|null
     */
    public function buildStatusMessage(Job $job, JobStatus $toStatus, bool $includeDeliveryPin = true): ?array
    {
        $template = $this->appContent->notificationTemplate($toStatus->value);

        if ($template === null) {
            return null;
        }

        $values = [
            '{reference}' => $job->reference,
            '{rider_name}' => $job->rider?->name ? "Rider {$job->rider->name}" : 'A rider',
            '{depot_name}' => $job->depot?->name ?? 'the depot',
            '{dropoff_address}' => $job->dropoff_address,
            '{delivery_pin}' => $includeDeliveryPin ? $job->delivery_pin : 'available in your Pikit app',
            '{waybill_number}' => $job->waybill_number ?? '',
        ];

        return [
            'title' => strtr($template['title'], $values),
            'body' => strtr($template['body'], $values),
        ];
    }

    /**
     * Send push notification to a user's registered devices.
     */
    public function sendPushNotification(User $user, string $title, string $body, array $data = []): int
    {
        $deviceTokenIds = $user->deviceTokens()->pluck('id');

        if ($deviceTokenIds->isEmpty()) {
            return 0;
        }

        if ($this->firebaseConfiguration->credentialsPath() === null) {
            Log::warning('Push notification delivery skipped because Firebase credentials are not configured.', [
                'user_id' => $user->id,
                'device_count' => $deviceTokenIds->count(),
            ]);

            return 0;
        }

        foreach ($deviceTokenIds as $deviceTokenId) {
            SendCustomerPushNotification::dispatch(
                (int) $deviceTokenId,
                $title,
                $body,
                $data,
            );
        }

        return $deviceTokenIds->count();
    }

    public function sendInAppNotification(User $user, string $title, string $body, array $data = []): string
    {
        $notification = new CustomerAppNotification($title, $body, $data);
        $notification->id = (string) Str::uuid();
        $user->notify($notification);

        return $notification->id;
    }

    public function sendCustomerNotification(User $user, string $title, string $body, array $data = []): void
    {
        $notificationId = $this->sendInAppNotification($user, $title, $body, $data);
        $this->sendPushNotification(
            $user,
            $title,
            $body,
            array_merge($data, ['notification_id' => $notificationId]),
        );
    }

    public function sendOperationsNotification(string $title, string $body, array $data = []): int
    {
        $admins = User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('status', UserStatus::ACTIVE->value)
            ->orderBy('id')
            ->get();

        foreach ($admins as $admin) {
            $this->sendInAppNotification($admin, $title, $body, $data);
        }

        return $admins->count();
    }

    /**
     * Generate a direct WhatsApp message link for SMS/chat fallback.
     */
    public function generateWhatsAppLink(string $phone, string $message): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);

        // Normalize Nigerian local 080... to 23480...
        if (str_starts_with($clean, '0') && strlen($clean) === 11) {
            $clean = '234'.substr($clean, 1);
        }

        return 'https://wa.me/'.$clean.'?text='.urlencode($message);
    }
}

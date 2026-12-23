<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Services\PushNotificationGateway;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendCustomerPushNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(
        public readonly int $deviceTokenId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {
        $this->afterCommit = true;
    }

    public function handle(PushNotificationGateway $gateway): void
    {
        $deviceToken = DeviceToken::query()->find($this->deviceTokenId);
        if (! $deviceToken) {
            return;
        }

        $gateway->send($deviceToken, $this->title, $this->body, $this->data);
    }
}

<?php

namespace App\Services;

use App\Models\DeviceToken;

interface PushNotificationGateway
{
    public function send(DeviceToken $deviceToken, string $title, string $body, array $data = []): void;
}

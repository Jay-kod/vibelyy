<?php

namespace App\Services;

use App\Models\DeviceToken;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FirebasePushNotificationGateway implements PushNotificationGateway
{
    public function __construct(
        private readonly FirebaseConfiguration $firebaseConfiguration,
    ) {}

    public function send(DeviceToken $deviceToken, string $title, string $body, array $data = []): void
    {
        $credentialsPath = $this->firebaseConfiguration->credentialsPath();
        if ($credentialsPath === null) {
            throw new RuntimeException('Firebase credentials are not configured.');
        }

        $message = CloudMessage::new()
            ->toToken($deviceToken->token)
            ->withNotification(Notification::create($title, $body));

        $pushData = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $pushData[(string) $key] = (string) $value;
            }
        }

        if ($pushData !== []) {
            $message = $message->withData($pushData);
        }

        try {
            (new Factory())
                ->withServiceAccount($credentialsPath)
                ->createMessaging()
                ->send($message);
        } catch (NotFound) {
            $deviceToken->delete();
            Log::info('Removed an unregistered Firebase device token.', [
                'device_token_id' => $deviceToken->id,
            ]);
        }
    }
}

<?php

namespace App\Notifications;

use App\Notifications\Channels\BrevoEmailChannel;
use App\Services\IntegrationCredentialService;
use Illuminate\Auth\Notifications\VerifyEmail;

class BrevoVerifyEmail extends VerifyEmail
{
    public function via($notifiable)
    {
        return app(IntegrationCredentialService::class)->brevoEmailConfigured()
            ? [BrevoEmailChannel::class]
            : parent::via($notifiable);
    }
}

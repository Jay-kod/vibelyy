<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\BrevoVerifyEmail;
use App\Services\BrevoEmailService;

class BrevoEmailChannel
{
    public function __construct(
        private readonly BrevoEmailService $brevoEmail,
    ) {}

    public function send(User $notifiable, BrevoVerifyEmail $notification): void
    {
        $this->brevoEmail->sendVerificationEmail($notifiable, $notification->toMail($notifiable));
    }
}

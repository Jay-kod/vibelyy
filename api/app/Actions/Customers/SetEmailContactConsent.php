<?php

namespace App\Actions\Customers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class SetEmailContactConsent
{
    public const CONSENT_VERSION = 'email-contact-v1';

    public function execute(User $user, bool $consented): User
    {
        if ($user->role !== UserRole::CUSTOMER) {
            throw new AuthorizationException('Only customer accounts can set email contact consent.');
        }

        $user->forceFill([
            'email_contact_consented' => $consented,
            'email_contact_consent_updated_at' => now(),
            'email_contact_consent_version' => self::CONSENT_VERSION,
        ])->save();

        return $user->fresh();
    }
}

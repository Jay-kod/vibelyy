<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;

class VerifyCustomerEmail
{
    public function execute(int $userId, string $hash): void
    {
        $user = User::query()->findOrFail($userId);

        if (
            ! in_array($user->role, [UserRole::CUSTOMER, UserRole::RIDER], true)
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)
        ) {
            throw new AuthorizationException('This email verification link is invalid.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            Event::dispatch(new Verified($user));
        }
    }
}

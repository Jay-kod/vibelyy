<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\User;

class PrototypeVerificationSimulation
{
    public function isEnabled(): bool
    {
        return app()->environment(['local', 'testing'])
            || (bool) config('pikit.verification_simulation.enabled', false);
    }

    public function allows(User $user): bool
    {
        if ($user->role !== UserRole::CUSTOMER) {
            return false;
        }

        if (app()->environment(['local', 'testing'])) {
            return true;
        }

        if (! (bool) config('pikit.verification_simulation.enabled', false)) {
            return false;
        }

        return in_array(
            strtolower(trim($user->email)),
            config('pikit.verification_simulation.emails', []),
            true
        );
    }

    public function mayReassignDuplicatePhones(): bool
    {
        return app()->environment(['local', 'testing']);
    }
}

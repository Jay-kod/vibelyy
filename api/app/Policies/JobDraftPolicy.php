<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\JobDraft;
use App\Models\User;

class JobDraftPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::CUSTOMER;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::CUSTOMER;
    }

    public function view(User $user, JobDraft $draft): bool
    {
        return $user->role === UserRole::CUSTOMER && $draft->user_id === $user->id;
    }

    public function update(User $user, JobDraft $draft): bool
    {
        return $user->role === UserRole::CUSTOMER && $draft->user_id === $user->id;
    }

    public function delete(User $user, JobDraft $draft): bool
    {
        return $user->role === UserRole::CUSTOMER && $draft->user_id === $user->id;
    }
}

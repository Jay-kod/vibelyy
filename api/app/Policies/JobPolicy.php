<?php

namespace App\Policies;

use App\Enums\JobStatus;
use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\User;

class JobPolicy
{
    /**
     * Determine whether the user can view any jobs.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the specific job.
     */
    public function view(User $user, Job $job): bool
    {
        // Admin sees all
        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        // Customer sees only their jobs
        if ($job->customer_id === $user->id) {
            return true;
        }

        // Rider sees only their assigned jobs
        if ($job->rider_id === $user->id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can create jobs.
     */
    public function create(User $user): bool
    {
        return $user->profile_completed_at !== null && $user->hasApprovedKyc();
    }

    /**
     * Determine whether the customer can cancel the job.
     */
    public function cancel(User $user, Job $job): bool
    {
        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        // Only the customer can cancel their own job
        if ($job->customer_id !== $user->id) {
            return false;
        }

        // Customer can only cancel before picked up
        return in_array($job->status, [
            \App\Enums\JobStatus::AWAITING_PAYMENT,
            \App\Enums\JobStatus::PAID,
            \App\Enums\JobStatus::RIDER_ASSIGNED,
            \App\Enums\JobStatus::AT_DEPOT,
        ], true);
    }

    /**
     * Determine whether the rider can update the job's progress status.
     */
    public function updateRiderStatus(User $user, Job $job): bool
    {
        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        return $this->isApprovedRider($user) && $job->rider_id === $user->id;
    }

    /**
     * Determine whether the rider can upload proof photos for the job.
     */
    public function uploadPhoto(User $user, Job $job): bool
    {
        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        return $this->isApprovedRider($user) && $job->rider_id === $user->id;
    }

    /**
     * Determine whether the rider can verify the delivery PIN.
     */
    public function verifyPin(User $user, Job $job): bool
    {
        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        return $this->isApprovedRider($user) && $job->rider_id === $user->id;
    }

    /**
     * Determine whether the customer can approve or decline a revised load fee.
     */
    public function approveLoad(User $user, Job $job): bool
    {
        return $job->customer_id === $user->id
            && $job->status === JobStatus::AT_DEPOT
            && $job->load_approval_status === 'pending';
    }

    private function isApprovedRider(User $user): bool
    {
        return $user->role === UserRole::RIDER
            && $user->riderProfile()->where('status', RiderStatus::APPROVED->value)->exists();
    }
}

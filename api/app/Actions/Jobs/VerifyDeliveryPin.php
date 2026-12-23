<?php

namespace App\Actions\Jobs;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VerifyDeliveryPin
{
    public function __construct(
        protected TransitionJobStatus $transitionJobStatus
    ) {}

    /**
     * Verify the 4-digit customer delivery PIN and complete the delivery transition.
     *
     * @throws ValidationException
     */
    public function execute(Job $job, string $enteredPin, User $actor): Job
    {
        $result = DB::transaction(function () use ($job, $enteredPin, $actor): array {
            $lockedJob = Job::query()->lockForUpdate()->findOrFail($job->id);

            // 1. Job must be in ARRIVED status
            if ($lockedJob->status !== JobStatus::ARRIVED) {
                return [
                    'error_field' => 'status',
                    'error_message' => "Delivery PIN can only be verified when job is 'arrived', currently '{$lockedJob->status->value}'.",
                ];
            }

            // 2. Check for max failed attempts lockout (capped at 3)
            if ($lockedJob->pin_attempts >= 3) {
                return [
                    'error_field' => 'pin',
                    'error_message' => 'Delivery PIN verification is locked due to too many failed attempts. Please contact support.',
                ];
            }

            // 3. Constant-time PIN comparison
            if (! hash_equals((string) $lockedJob->delivery_pin, $enteredPin)) {
                $lockedJob->pin_attempts = $lockedJob->pin_attempts + 1;
                $lockedJob->save();

                $remaining = 3 - $lockedJob->pin_attempts;

                if ($remaining <= 0) {
                    return [
                        'error_field' => 'pin',
                        'error_message' => 'Incorrect delivery PIN. Job delivery PIN verification is now locked.',
                    ];
                }

                return [
                    'error_field' => 'pin',
                    'error_message' => "Incorrect delivery PIN. {$remaining} attempt(s) remaining.",
                ];
            }

            // 4. Success: transition to DELIVERED
            return [
                'job' => $this->transitionJobStatus->execute(
                    job: $lockedJob,
                    toStatus: JobStatus::DELIVERED,
                    actor: $actor,
                    note: 'Delivery PIN verified by receiver'
                ),
            ];
        });

        if (isset($result['error_field'])) {
            throw ValidationException::withMessages([
                $result['error_field'] => [$result['error_message']],
            ]);
        }

        return $result['job'];
    }
}

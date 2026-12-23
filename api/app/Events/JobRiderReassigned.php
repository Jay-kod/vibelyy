<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class JobRiderReassigned
{
    use Dispatchable;

    public function __construct(
        public readonly int $jobId,
        public readonly string $reference,
        public readonly int $customerId,
        public readonly string $customerName,
        public readonly ?int $previousRiderId,
        public readonly ?string $previousRiderName,
        public readonly int $newRiderId,
        public readonly string $newRiderName,
        public readonly int $actorId,
        public readonly string $actorName,
        public readonly string $reason,
    ) {}
}

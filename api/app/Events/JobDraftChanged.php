<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

class JobDraftChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $draftId,
        public readonly int $customerId,
        public readonly string $customerName,
        public readonly string $change,
    ) {}
}

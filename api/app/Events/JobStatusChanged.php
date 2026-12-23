<?php

namespace App\Events;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class JobStatusChanged
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Job $job,
        public ?JobStatus $fromStatus,
        public JobStatus $toStatus,
        public ?User $actor = null,
        public ?string $note = null
    ) {}
}

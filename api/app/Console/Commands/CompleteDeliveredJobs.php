<?php

namespace App\Console\Commands;

use App\Actions\Jobs\TransitionJobStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Job;
use App\Models\User;
use Illuminate\Console\Command;

class CompleteDeliveredJobs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'jobs:complete-delivered {--hours=24 : Hours after delivery before auto-completing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Auto-complete delivered jobs with no open disputes after the review window.';

    /**
     * Execute the console command.
     */
    public function handle(TransitionJobStatus $action): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $threshold = now()->subHours($hours);

        $jobs = Job::query()
            ->where('status', JobStatus::DELIVERED)
            ->where(function ($query) use ($threshold): void {
                $query->where('delivered_at', '<=', $threshold)
                    ->orWhere(function ($fallback) use ($threshold): void {
                        $fallback->whereNull('delivered_at')
                            ->where('updated_at', '<=', $threshold);
                    });
            })
            ->whereDoesntHave('disputes', fn ($query) => $query->where('status', 'open'))
            ->get();

        if ($jobs->isEmpty()) {
            $this->info('No delivered jobs ready for auto-completion.');

            return self::SUCCESS;
        }

        $systemActor = User::query()
            ->where('role', UserRole::ADMIN->value)
            ->where('status', UserStatus::ACTIVE->value)
            ->orderBy('id')
            ->first();

        $count = 0;
        foreach ($jobs as $job) {
            $actor = $systemActor ?? $job->customer;

            $action->execute(
                job: $job,
                toStatus: JobStatus::COMPLETED,
                actor: $actor,
                note: "Auto-completed {$hours} hours after delivery."
            );

            $count++;
        }

        $this->info("Successfully completed {$count} delivered job(s).");

        return self::SUCCESS;
    }
}

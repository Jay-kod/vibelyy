<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Models\Job;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AlertStuckJobs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'jobs:alert-stuck {--depot-hours=2 : Hours threshold for at_depot} {--transit-hours=3 : Hours threshold for in_transit}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Detect and alert on jobs lingering in depot or in transit for excessive duration.';

    /**
     * Execute the console command.
     */
    public function handle(NotificationService $notifications): int
    {
        $depotThreshold = now()->subHours((int) $this->option('depot-hours'));
        $transitThreshold = now()->subHours((int) $this->option('transit-hours'));

        $stuckAtDepot = Job::with(['depot', 'rider'])
            ->where('status', JobStatus::AT_DEPOT)
            ->where('updated_at', '<=', $depotThreshold)
            ->get();

        $stuckInTransit = Job::with(['depot', 'rider', 'customer'])
            ->where('status', JobStatus::IN_TRANSIT)
            ->where('updated_at', '<=', $transitThreshold)
            ->get();

        $totalStuck = $stuckAtDepot->count() + $stuckInTransit->count();

        if ($totalStuck === 0) {
            $this->info('No stuck jobs detected. All operations normal.');
            return self::SUCCESS;
        }

        foreach ($stuckAtDepot as $job) {
            $msg = "ALERT: Job #{$job->reference} has been at depot ({$job->depot?->name}) for more than {$this->option('depot-hours')} hours. Rider ID: {$job->rider_id}";
            $this->warn($msg);
            Log::warning($msg, ['job_id' => $job->id, 'rider_id' => $job->rider_id]);
            $notifications->sendOperationsNotification('Stuck delivery alert', $msg, [
                'job_id' => (string) $job->id,
                'status' => JobStatus::AT_DEPOT->value,
            ]);
        }

        foreach ($stuckInTransit as $job) {
            $msg = "ALERT: Job #{$job->reference} has been in transit for more than {$this->option('transit-hours')} hours. Rider ID: {$job->rider_id}, Receiver: {$job->receiver_phone}";
            $this->warn($msg);
            Log::warning($msg, ['job_id' => $job->id, 'rider_id' => $job->rider_id]);
            $notifications->sendOperationsNotification('Stuck delivery alert', $msg, [
                'job_id' => (string) $job->id,
                'status' => JobStatus::IN_TRANSIT->value,
            ]);
        }

        $this->warn("Total stuck jobs flagged: {$totalStuck}");

        return self::SUCCESS;
    }
}

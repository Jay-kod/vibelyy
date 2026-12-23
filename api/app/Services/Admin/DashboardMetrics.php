<?php

namespace App\Services\Admin;

use App\Enums\JobStatus;
use App\Enums\PaymentStatus;
use App\Enums\RiderStatus;
use App\Models\AppInstallation;
use App\Models\Dispute;
use App\Models\Job;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Rider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DashboardMetrics
{
    /**
     * @return array{
     *     revenue_today_kobo: int,
     *     commission_today_kobo: int,
     *     available_riders: int,
     *     paid_unassigned: int,
     *     stuck_jobs: int,
     *     failed_pickups: int,
     *     failed_deliveries: int,
     *     open_disputes: int,
     *     reported_installations: int,
     *     status_counts: array<string, int>
     * }
     */
    public function todayOperations(): array
    {
        $start = CarbonImmutable::now()->startOfDay();
        $end = CarbonImmutable::now()->endOfDay();

        return [
            'revenue_today_kobo' => (int) Payment::query()
                ->where('status', PaymentStatus::SUCCESS->value)
                ->whereBetween('paid_at', [$start, $end])
                ->sum('amount_kobo'),
            'commission_today_kobo' => (int) Job::query()
                ->whereHas('payments', fn (Builder $query): Builder => $query
                    ->where('status', PaymentStatus::SUCCESS->value)
                    ->whereBetween('paid_at', [$start, $end]))
                ->sum('commission_kobo'),
            'available_riders' => Rider::query()
                ->where('status', RiderStatus::APPROVED->value)
                ->where('is_available', true)
                ->count(),
            'paid_unassigned' => $this->unassignedPaidJobCount(),
            'stuck_jobs' => Job::query()
                ->where(function (Builder $query): void {
                    $query->where(function (Builder $query): void {
                        $query->where('status', JobStatus::AT_DEPOT->value)
                            ->where('updated_at', '<=', now()->subHours(2));
                    })->orWhere(function (Builder $query): void {
                        $query->where('status', JobStatus::IN_TRANSIT->value)
                            ->where('updated_at', '<=', now()->subHours(3));
                    });
                })
                ->count(),
            'failed_pickups' => Job::query()->where('status', JobStatus::FAILED_PICKUP->value)->count(),
            'failed_deliveries' => Job::query()->where('status', JobStatus::FAILED_DELIVERY->value)->count(),
            'open_disputes' => Dispute::query()->where('status', 'open')->count(),
            'reported_installations' => AppInstallation::query()->count(),
            'status_counts' => $this->statusCounts(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $counts = Job::query()
            ->selectRaw('status, COUNT(*) AS status_count')
            ->groupBy('status')
            ->pluck('status_count', 'status');

        return collect(JobStatus::cases())
            ->mapWithKeys(fn (JobStatus $status): array => [$status->value => (int) $counts->get($status->value, 0)])
            ->all();
    }

    /**
     * @return array{
     *     collections: int,
     *     previous_collections: int,
     *     jobs: int,
     *     previous_jobs: int,
     *     average_payment: int,
     *     previous_average_payment: int,
     *     available_riders: int
     * }
     */
    public function overview(): array
    {
        $currentEnd = CarbonImmutable::now()->endOfDay();
        $currentStart = $currentEnd->startOfDay()->subDays(29);
        $previousEnd = $currentStart->subSecond();
        $previousStart = $currentStart->subDays(30);

        return [
            'collections' => $this->collectionsBetween($currentStart, $currentEnd),
            'previous_collections' => $this->collectionsBetween($previousStart, $previousEnd),
            'jobs' => $this->jobsCreatedBetween($currentStart, $currentEnd),
            'previous_jobs' => $this->jobsCreatedBetween($previousStart, $previousEnd),
            'average_payment' => $this->averagePaymentBetween($currentStart, $currentEnd),
            'previous_average_payment' => $this->averagePaymentBetween($previousStart, $previousEnd),
            'available_riders' => Rider::query()
                ->where('status', RiderStatus::APPROVED->value)
                ->where('is_available', true)
                ->count(),
        ];
    }

    /**
     * @return array{labels: list<string>, values: list<int>}
     */
    public function dailyCollections(int $days): array
    {
        return $this->dailyTotals($this->collectedPayments(), 'paid_at', $days);
    }

    /**
     * @return array{labels: list<string>, values: list<int>}
     */
    public function dailyProcessedRefunds(int $days): array
    {
        return $this->dailyTotals(
            Refund::query()->where('status', 'processed'),
            'created_at',
            $days,
        );
    }

    /**
     * @return array{labels: list<string>, values: list<int>}
     */
    public function collectionsBySpeedTier(int $days): array
    {
        $end = CarbonImmutable::now()->endOfDay();
        $start = $end->startOfDay()->subDays(max(1, $days) - 1);

        $rows = Payment::query()
            ->join('jobs', 'jobs.id', '=', 'payments.job_id')
            ->join('speed_tiers', 'speed_tiers.id', '=', 'jobs.speed_tier_id')
            ->whereIn('payments.status', $this->collectedPaymentStatuses())
            ->whereNotNull('payments.paid_at')
            ->whereBetween('payments.paid_at', [$start, $end])
            ->selectRaw('speed_tiers.name AS tier, SUM(payments.amount_kobo) AS total_kobo')
            ->groupBy('speed_tiers.name')
            ->orderBy('speed_tiers.name')
            ->get();

        return [
            'labels' => $rows->pluck('tier')->all(),
            'values' => $rows->map(fn (object $row): int => (int) $row->total_kobo)->all(),
        ];
    }

    public function pendingRiderCount(): int
    {
        return Rider::query()
            ->where('status', RiderStatus::PENDING->value)
            ->count();
    }

    public function unassignedPaidJobCount(): int
    {
        return Job::query()
            ->where('status', JobStatus::PAID->value)
            ->whereNull('rider_id')
            ->count();
    }

    private function collectionsBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (int) $this->collectedPayments()
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount_kobo');
    }

    private function jobsCreatedBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return Job::query()
            ->whereBetween('created_at', [$start, $end])
            ->count();
    }

    private function averagePaymentBetween(CarbonImmutable $start, CarbonImmutable $end): int
    {
        $payments = $this->collectedPayments()
            ->whereBetween('paid_at', [$start, $end]);
        $count = (clone $payments)->count();

        if ($count === 0) {
            return 0;
        }

        return intdiv((int) (clone $payments)->sum('amount_kobo'), $count);
    }

    private function collectedPayments(): Builder
    {
        return Payment::query()
            ->whereIn('status', $this->collectedPaymentStatuses())
            ->whereNotNull('paid_at');
    }

    /**
     * @return list<string>
     */
    private function collectedPaymentStatuses(): array
    {
        return [
            PaymentStatus::SUCCESS->value,
            PaymentStatus::REFUNDED->value,
        ];
    }

    /**
     * @return array{labels: list<string>, values: list<int>}
     */
    private function dailyTotals(Builder $query, string $dateColumn, int $days): array
    {
        $days = max(1, $days);
        $end = CarbonImmutable::now()->endOfDay();
        $start = $end->startOfDay()->subDays($days - 1);
        $dateExpression = "DATE({$dateColumn})";

        $rows = $query
            ->whereBetween($dateColumn, [$start, $end])
            ->selectRaw("{$dateExpression} AS period_day, SUM(amount_kobo) AS total_kobo")
            ->groupByRaw($dateExpression)
            ->orderByRaw($dateExpression)
            ->get();

        if ($rows->isEmpty()) {
            return [
                'labels' => [],
                'values' => [],
            ];
        }

        $totals = $rows->mapWithKeys(
            fn (object $row): array => [(string) $row->period_day => (int) $row->total_kobo],
        );
        $labels = [];
        $values = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $labels[] = $day->format('M j');
            $values[] = $totals->get($day->toDateString(), 0);
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }
}

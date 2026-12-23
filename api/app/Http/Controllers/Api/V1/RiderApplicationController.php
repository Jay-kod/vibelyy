<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Riders\ApplyAsRider;
use App\Enums\JobStatus;
use App\Enums\RiderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\ApplyAsRiderRequest;
use App\Http\Resources\RiderResource;
use App\Models\Job;
use App\Models\RiderPayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RiderApplicationController extends Controller
{
    /**
     * Submit application to become a rider.
     */
    public function apply(ApplyAsRiderRequest $request, ApplyAsRider $action): JsonResponse
    {
        $rider = $action->execute(
            user: $request->user(),
            data: $request->validated(),
            idDocument: $request->file('id_document')
        );

        return response()->json([
            'rider' => new RiderResource($rider),
            'message' => 'Rider application submitted successfully.',
        ], Response::HTTP_CREATED);
    }

    /**
     * View the authenticated user's rider profile status.
     */
    public function profile(Request $request): JsonResponse
    {
        $rider = $request->user()->riderProfile()->first();

        if (! $rider) {
            return response()->json([
                'applied' => false,
                'rider' => null,
            ], Response::HTTP_OK);
        }

        $activeJobsCount = Job::query()
            ->where('rider_id', $rider->user_id)
            ->whereIn('status', [
                JobStatus::RIDER_ASSIGNED->value,
                JobStatus::AT_DEPOT->value,
                JobStatus::PICKED_UP->value,
                JobStatus::IN_TRANSIT->value,
                JobStatus::ARRIVED->value,
            ])
            ->count();

        $completedStatuses = [
            JobStatus::DELIVERED->value,
            JobStatus::COMPLETED->value,
        ];
        $completedJobsCount = Job::query()
            ->where('rider_id', $rider->user_id)
            ->whereIn('status', $completedStatuses)
            ->count();
        $totalEarnedKobo = (int) Job::query()
            ->where('rider_id', $rider->user_id)
            ->whereIn('status', $completedStatuses)
            ->sum('rider_earning_kobo');
        $paidOutKobo = (int) RiderPayout::query()
            ->where('rider_id', $rider->user_id)
            ->where('status', 'paid')
            ->sum('amount_kobo');

        return response()->json([
            'applied' => true,
            'rider' => new RiderResource($rider->load('user')),
            'stats' => [
                'active_jobs_count' => $activeJobsCount,
                'completed_jobs_count' => $completedJobsCount,
                'total_earned_kobo' => $totalEarnedKobo,
                'paid_out_kobo' => $paidOutKobo,
                'pending_payout_kobo' => max(0, $totalEarnedKobo - $paidOutKobo),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Toggle rider online/offline availability.
     */
    public function toggleAvailability(Request $request): JsonResponse
    {
        $rider = $request->user()->riderProfile()->first();

        if (! $rider || $rider->status !== RiderStatus::APPROVED) {
            return response()->json([
                'message' => 'Only approved riders can toggle availability.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isAvailable = $request->boolean('is_available', ! $rider->is_available);
        $rider->update(['is_available' => $isAvailable]);

        return response()->json([
            'is_available' => $isAvailable,
            'message' => $isAvailable ? 'You are now online.' : 'You are now offline.',
        ], Response::HTTP_OK);
    }
}


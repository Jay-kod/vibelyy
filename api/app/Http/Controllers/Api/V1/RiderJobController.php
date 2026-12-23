<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Jobs\TransitionJobStatus;
use App\Actions\Jobs\UploadJobPhoto;
use App\Actions\Jobs\VerifyDeliveryPin;
use App\Actions\Jobs\VerifyJobLoad;
use App\Enums\JobStatus;
use App\Enums\PhotoType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\UpdateJobStatusRequest;
use App\Http\Requests\Rider\UploadJobPhotoRequest;
use App\Http\Requests\Rider\VerifyDeliveryPinRequest;
use App\Http\Requests\Rider\VerifyJobLoadRequest;
use App\Http\Resources\JobPhotoResource;
use App\Http\Resources\JobResource;
use App\Models\Job;
use App\Models\SizeTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RiderJobController extends Controller
{
    /**
     * List jobs assigned to the authenticated rider.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Job::with(['depot', 'customer', 'photos'])
            ->where('rider_id', $request->user()->id)
            ->latest('id');

        $scope = $request->query('scope', 'active');

        if ($scope === 'active') {
            $query->whereIn('status', [
                JobStatus::RIDER_ASSIGNED->value,
                JobStatus::AT_DEPOT->value,
                JobStatus::PICKED_UP->value,
                JobStatus::IN_TRANSIT->value,
                JobStatus::ARRIVED->value,
            ]);
        } elseif ($scope === 'completed') {
            $query->whereIn('status', [
                JobStatus::DELIVERED->value,
                JobStatus::COMPLETED->value,
                JobStatus::FAILED_PICKUP->value,
                JobStatus::FAILED_DELIVERY->value,
                JobStatus::CANCELLED->value,
            ]);
        }

        $jobs = $query->paginate(15);

        return JobResource::collection($jobs);
    }

    /**
     * Get a single assigned job's details.
     */
    public function show(Job $job): JobResource
    {
        $this->authorize('view', $job);

        return new JobResource(
            $job->load(['depot', 'customer', 'sizeTier', 'verifiedSizeTier', 'photos', 'statusHistory.actor', 'priceLines'])
        );
    }

    /**
     * Update an assigned job's progress status.
     */
    public function updateStatus(
        UpdateJobStatusRequest $request,
        Job $job,
        TransitionJobStatus $action
    ): JsonResponse {
        $this->authorize('updateRiderStatus', $job);

        $toStatus = JobStatus::from($request->validated('status'));

        $updatedJob = $action->execute(
            job: $job,
            toStatus: $toStatus,
            actor: $request->user(),
            note: $request->validated('note')
        );

        return response()->json([
            'job' => new JobResource($updatedJob),
            'message' => "Job status updated to '{$toStatus->value}'.",
        ], Response::HTTP_OK);
    }

    /**
     * Upload a proof photo for an assigned job.
     */
    public function uploadPhoto(
        UploadJobPhotoRequest $request,
        Job $job,
        UploadJobPhoto $action
    ): JsonResponse {
        $this->authorize('uploadPhoto', $job);

        $photo = $action->execute(
            job: $job,
            uploader: $request->user(),
            file: $request->file('photo'),
            type: PhotoType::from($request->validated('type'))
        );

        return response()->json([
            'photo' => new JobPhotoResource($photo),
            'message' => 'Proof photo uploaded successfully.',
        ], Response::HTTP_CREATED);
    }

    /**
     * Record rider-verified physical weight/size at the depot.
     */
    public function verifyLoad(
        VerifyJobLoadRequest $request,
        Job $job,
        VerifyJobLoad $action
    ): JsonResponse {
        $this->authorize('updateRiderStatus', $job);

        $verifiedSizeTier = SizeTier::query()->findOrFail($request->validated('verified_size_tier_id'));
        $weight = $request->validated('verified_weight_kg');

        $updatedJob = $action->execute(
            job: $job,
            actor: $request->user(),
            verifiedSizeTier: $verifiedSizeTier,
            verifiedWeightKg: $weight !== null ? (float) $weight : null,
            note: $request->validated('note'),
        );

        $requiresApproval = $updatedJob->load_approval_status === 'pending';

        return response()->json([
            'job' => new JobResource($updatedJob),
            'message' => $requiresApproval
                ? 'Load verified. Waiting for customer approval of the updated delivery fee before pickup.'
                : 'Load verified and matches the quoted fee.',
        ], Response::HTTP_OK);
    }

    /**
     * Verify the delivery PIN given by the receiver.
     */
    public function verifyPin(
        VerifyDeliveryPinRequest $request,
        Job $job,
        VerifyDeliveryPin $action
    ): JsonResponse {
        $this->authorize('verifyPin', $job);

        $updatedJob = $action->execute(
            job: $job,
            enteredPin: $request->validated('pin'),
            actor: $request->user()
        );

        return response()->json([
            'job' => new JobResource($updatedJob),
            'message' => 'Delivery PIN verified successfully. Job marked as delivered.',
        ], Response::HTTP_OK);
    }
}

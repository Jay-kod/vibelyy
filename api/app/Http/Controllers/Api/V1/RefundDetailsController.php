<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SubmitRefundDetailsRequest;
use App\Models\RefundDetailsRequest as RefundDetailsRequestModel;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefundDetailsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'requests' => $request->user()->refundDetailsRequests()
                ->with('refund.job:id,reference')
                ->latest('requested_at')
                ->get()
                ->map(fn (RefundDetailsRequestModel $item): array => [
                    'id' => $item->id,
                    'refund_id' => $item->refund_id,
                    'job_reference' => $item->refund?->job?->reference,
                    'status' => $item->status,
                    'request_note' => $item->request_note,
                    'requested_at' => $item->requested_at?->toISOString(),
                    'submitted_at' => $item->submitted_at?->toISOString(),
                ])
                ->values(),
        ]);
    }

    public function submit(
        SubmitRefundDetailsRequest $request,
        RefundDetailsRequestModel $refundDetailsRequest,
        AuditLogger $auditLogger,
    ): JsonResponse {
        abort_unless($refundDetailsRequest->user_id === $request->user()->id, 404);
        abort_unless($refundDetailsRequest->status === 'requested', 409, 'This refund details request is no longer open.');

        $refundDetailsRequest->update([
            ...$request->validated(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $auditLogger->record(
            $request->user(),
            'refund_details.submitted',
            $refundDetailsRequest,
            ['status' => 'requested'],
            ['status' => 'submitted'],
        );

        return response()->json([
            'message' => 'Refund bank details submitted securely.',
            'status' => $refundDetailsRequest->status,
        ], Response::HTTP_OK);
    }
}

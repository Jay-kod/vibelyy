<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RefundDetailsRequest;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminRefundDetailsController extends Controller
{
    public function show(
        Request $request,
        RefundDetailsRequest $detailsRequest,
        AuditLogger $auditLogger,
    ): JsonResponse {
        abort_unless(
            AdminTotpController::hasStepUp($request, 'refund-details:'.$detailsRequest->id),
            403,
            'Verify Google Authenticator before viewing refund bank details.',
        );
        abort_unless($detailsRequest->status === 'submitted', 409, 'The customer has not submitted bank details.');

        $auditLogger->record($request->user(), 'refund_details.viewed', $detailsRequest, null, [
            'status' => $detailsRequest->status,
        ]);
        AdminTotpController::clearStepUp($request);

        return response()->json([
            'request' => [
                'id' => $detailsRequest->id,
                'refund_id' => $detailsRequest->refund_id,
                'bank_name' => $detailsRequest->bank_name,
                'account_name' => $detailsRequest->account_name,
                'account_number' => $detailsRequest->account_number,
                'submitted_at' => $detailsRequest->submitted_at?->toIso8601String(),
            ],
        ]);
    }
}

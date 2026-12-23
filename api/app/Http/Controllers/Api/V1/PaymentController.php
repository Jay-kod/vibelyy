<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payments\InitializePayment;
use App\Http\Controllers\Controller;
use App\Models\Job;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    /**
     * Initialize Paystack checkout for an awaiting_payment job.
     */
    public function pay(Request $request, Job $job, InitializePayment $action): JsonResponse
    {
        $this->authorize('view', $job);

        if ($job->customer_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Only the customer who requested the delivery can initiate payment.',
            ], Response::HTTP_FORBIDDEN);
        }

        $result = $action->execute($job, $request->user());

        return response()->json([
            'authorization_url' => $result['authorization_url'],
            'access_code' => $result['access_code'],
            'reference' => $result['reference'],
            'amount_kobo' => $job->total_kobo,
            'message' => 'Payment initialized successfully.',
        ], Response::HTTP_OK);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payments\ProcessPaystackWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PaystackWebhookController extends Controller
{
    /**
     * Handle incoming Paystack webhook events.
     */
    public function handle(Request $request, ProcessPaystackWebhook $action): JsonResponse
    {
        $result = $action->execute(
            payload: $request->all(),
            rawPayload: $request->getContent(),
            signature: $request->header('x-paystack-signature')
        );

        return response()->json($result, Response::HTTP_OK);
    }
}

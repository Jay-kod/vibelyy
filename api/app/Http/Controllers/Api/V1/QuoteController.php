<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pricing\QuoteRequest;
use App\Models\Depot;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use App\Services\Pricing\DeliveryAreaService;
use App\Services\Pricing\PriceCalculator;
use App\Services\Pricing\SignedDeliveryQuote;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class QuoteController extends Controller
{
    /**
     * Generate an itemized price quote for a delivery.
     */
    public function store(
        QuoteRequest $request,
        PriceCalculator $calculator,
        DeliveryAreaService $deliveryAreas,
        SignedDeliveryQuote $signedQuote
    ): JsonResponse {
        $validated = $request->validated();
        $deliveryAreas->assertDestinationSupported(
            (float) $validated['dropoff_lat'],
            (float) $validated['dropoff_lng'],
        );

        $depot = Depot::query()
            ->where('is_active', true)
            ->findOrFail($validated['depot_id']);
        $speedTier = SpeedTier::findOrFail($validated['speed_tier_id']);
        $sizeTier = SizeTier::findOrFail($validated['size_tier_id']);

        $quote = $calculator->quote(
            depot: $depot,
            speedTier: $speedTier,
            sizeTier: $sizeTier,
            dropoffLat: (float) $validated['dropoff_lat'],
            dropoffLng: (float) $validated['dropoff_lng'],
        );

        return response()->json(
            [...$quote, ...$signedQuote->issue($validated, $quote)],
            Response::HTTP_OK,
        );
    }
}

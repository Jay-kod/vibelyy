<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DepotResource;
use App\Http\Resources\SizeTierResource;
use App\Http\Resources\SpeedTierResource;
use App\Models\Depot;
use App\Models\SizeTier;
use App\Models\SpeedTier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ReferenceDataController extends Controller
{
    /**
     * Get active pickup depots.
     */
    public function depots(): AnonymousResourceCollection
    {
        $depots = Depot::query()
            ->where('is_active', true)
            ->orderBy('city')
            ->orderBy('name')
            ->get();

        return DepotResource::collection($depots);
    }

    /**
     * Get speed and size options for requesting a delivery.
     */
    public function options(): JsonResponse
    {
        $speedTiers = SpeedTier::query()->where('is_active', true)->get();
        $sizeTiers = SizeTier::query()->where('is_active', true)->get();

        return response()->json([
            'speed_tiers' => SpeedTierResource::collection($speedTiers),
            'size_tiers' => SizeTierResource::collection($sizeTiers),
        ], Response::HTTP_OK);
    }
}

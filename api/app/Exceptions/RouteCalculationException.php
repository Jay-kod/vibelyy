<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class RouteCalculationException extends RuntimeException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'code' => 'route_unavailable',
            'message' => $this->getMessage(),
        ], 503);
    }
}

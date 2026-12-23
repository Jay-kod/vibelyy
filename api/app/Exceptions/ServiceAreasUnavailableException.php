<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ServiceAreasUnavailableException extends RuntimeException
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'code' => 'service_areas_unavailable',
            'message' => $this->getMessage(),
        ], 503);
    }
}

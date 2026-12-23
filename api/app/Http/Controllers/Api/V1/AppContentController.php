<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\AppContentService;
use Illuminate\Http\JsonResponse;

class AppContentController
{
    public function __invoke(AppContentService $content): JsonResponse
    {
        return response()
            ->json($content->publicData())
            ->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\AppContentService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppContentAssetController
{
    public function __invoke(string $assetId, AppContentService $content): BinaryFileResponse
    {
        $path = $content->assetPath($assetId, publishedOnly: true);
        abort_unless(is_string($path), 404);

        return response()->file($path, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

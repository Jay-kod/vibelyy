<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AppContent\PublishAppContent;
use App\Actions\AppContent\SaveAppContentDraft;
use App\Actions\AppContent\UploadAppContentAsset;
use App\Http\Requests\Admin\PublishAppContentRequest;
use App\Http\Requests\Admin\SaveAppContentRequest;
use App\Http\Requests\Admin\UploadAppContentAssetRequest;
use App\Services\AppContentService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppContentController
{
    public function index(AppContentService $content): JsonResponse
    {
        return response()->json($content->adminData());
    }

    public function saveDraft(
        SaveAppContentRequest $request,
        SaveAppContentDraft $action,
    ): JsonResponse {
        $data = $request->validated();

        return response()->json([
            'message' => 'Draft saved.',
            'data' => $action->execute($request->user(), $data['content'], (int) $data['version']),
        ]);
    }

    public function publish(
        PublishAppContentRequest $request,
        PublishAppContent $action,
    ): JsonResponse {
        abort_unless(
            AdminTotpController::hasStepUp($request, 'app-content:publish'),
            403,
            'Verify Google Authenticator before publishing app content.',
        );
        $data = $request->validated();

        $response = response()->json([
            'message' => 'App content published.',
            'data' => $action->execute($request->user(), (int) $data['version']),
        ]);
        AdminTotpController::clearStepUp($request);

        return $response;
    }

    public function uploadAsset(
        UploadAppContentAssetRequest $request,
        UploadAppContentAsset $action,
    ): JsonResponse {
        return response()->json([
            'message' => 'Image uploaded.',
            'data' => $action->execute($request->user(), $request->file('image')),
        ], 201);
    }

    public function previewAsset(string $assetId, AppContentService $content): BinaryFileResponse
    {
        $path = $content->assetPath($assetId);
        abort_unless(is_string($path), 404);

        return response()->file($path, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

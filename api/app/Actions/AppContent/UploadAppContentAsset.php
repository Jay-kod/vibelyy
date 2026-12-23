<?php

namespace App\Actions\AppContent;

use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\AppContentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class UploadAppContentAsset
{
    public function execute(User $admin, UploadedFile $image): array
    {
        $extension = match ($image->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new \RuntimeException('Unsupported app content image type.'),
        };
        $assetId = (string) Str::uuid();
        $disk = Storage::disk('private');
        $path = $disk->putFileAs('app-content', $image, $assetId.'.'.$extension);

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('The app content image could not be stored.');
        }

        try {
            $service = app(AppContentService::class);
            DB::transaction(function () use ($service, $admin, $assetId, $path): void {
                $state = $service->state(forUpdate: true);
                $before = ['asset_count' => count($state['assets'])];
                $state['assets'][$assetId] = $path;
                $setting = $service->setting();
                $service->saveState($setting, $state);
                app(AuditLogger::class)->record(
                    $admin,
                    'app_content.asset_uploaded',
                    $setting,
                    $before,
                    ['asset_id' => $assetId],
                );
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        return [
            'asset_id' => $assetId,
            'preview_url' => '/admin/api/app-content/assets/'.$assetId,
        ];
    }
}

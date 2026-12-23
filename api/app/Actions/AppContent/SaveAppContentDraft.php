<?php

namespace App\Actions\AppContent;

use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\AppContentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveAppContentDraft
{
    public function execute(User $admin, array $content, int $expectedVersion): array
    {
        $service = app(AppContentService::class);

        return DB::transaction(function () use ($admin, $content, $expectedVersion, $service): array {
            $state = $service->state(forUpdate: true);

            if ($state['draft_version'] !== $expectedVersion) {
                throw ValidationException::withMessages([
                    'version' => 'App content changed in another session. Refresh the editor before saving.',
                ]);
            }

            foreach ($this->assetIds($content) as $assetId) {
                if (! $service->hasAsset($state, $assetId)) {
                    throw ValidationException::withMessages([
                        'content' => 'An image in this draft is no longer available. Upload it again before saving.',
                    ]);
                }
            }

            $setting = $service->setting();
            $before = [
                'version' => $state['draft_version'],
                'content' => $state['draft'],
            ];
            $state['draft'] = $content;
            $state['draft_version']++;
            $after = [
                'version' => $state['draft_version'],
                'content' => $content,
            ];
            $service->saveState($setting, $state);
            app(AuditLogger::class)->record($admin, 'app_content.draft_saved', $setting, $before, $after);

            return $service->adminData();
        });
    }

    private function assetIds(array $content): array
    {
        $ids = [];

        array_walk_recursive($content, function (mixed $value, string|int $key) use (&$ids): void {
            if ($key === 'image_asset_id' && is_string($value) && $value !== '') {
                $ids[] = $value;
            }
        });

        return array_unique($ids);
    }
}

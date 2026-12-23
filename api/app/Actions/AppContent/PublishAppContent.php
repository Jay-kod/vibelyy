<?php

namespace App\Actions\AppContent;

use App\Models\User;
use App\Services\Admin\AuditLogger;
use App\Services\AppContentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublishAppContent
{
    public function execute(User $admin, int $expectedVersion): array
    {
        $service = app(AppContentService::class);

        return DB::transaction(function () use ($admin, $expectedVersion, $service): array {
            $state = $service->state(forUpdate: true);

            if ($state['draft_version'] !== $expectedVersion) {
                throw ValidationException::withMessages([
                    'version' => 'App content changed in another session. Refresh before publishing.',
                ]);
            }

            $setting = $service->setting();
            $before = [
                'version' => $state['published_version'],
                'content' => $state['published'],
            ];
            $state['published'] = $state['draft'];
            $state['published_version']++;
            $state['published_at'] = now()->toIso8601String();
            $after = [
                'version' => $state['published_version'],
                'content' => $state['published'],
            ];
            $service->saveState($setting, $state);
            app(AuditLogger::class)->record($admin, 'app_content.published', $setting, $before, $after);

            return $service->adminData();
        });
    }
}

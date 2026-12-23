<?php

namespace App\Services;

use App\Models\AppInstallation;

class AppInstallationService
{
    public function report(string $installationId, string $platform, string $appVersion): void
    {
        AppInstallation::query()->updateOrCreate(
            ['installation_id' => $installationId],
            [
                'platform' => $platform,
                'app_version' => $appVersion,
                'last_seen_at' => now(),
            ],
        );
    }
}

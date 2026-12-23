<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\AppContentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AppContentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $disk = Storage::disk('private');
        $assetPaths = [];

        foreach (config('app_content.demo_assets') as $assetId => $filename) {
            $source = database_path('seeders/assets/app-content/'.$filename);
            $destination = 'app-content/demo/'.$filename;

            if (! is_file($source)) {
                throw new RuntimeException("The demo image is missing: {$source}");
            }

            if (! $disk->exists($destination)) {
                $contents = file_get_contents($source);
                if (! is_string($contents) || ! $disk->put($destination, $contents)) {
                    throw new RuntimeException("The demo image could not be copied to private storage: {$filename}");
                }
            }

            $assetPaths[$assetId] = $destination;
        }

        if (Setting::query()->where('key', AppContentService::SETTING_KEY)->exists()) {
            return;
        }

        $defaults = config('app_content.defaults');
        $demoDraft = array_replace_recursive($defaults, config('app_content.demo_draft'));
        $state = [
            'draft' => $demoDraft,
            'published' => $defaults,
            'draft_version' => 2,
            'published_version' => 1,
            'published_at' => null,
            'assets' => $assetPaths,
        ];

        Setting::query()->create([
            'key' => AppContentService::SETTING_KEY,
            'value' => json_encode($state, JSON_THROW_ON_ERROR),
        ]);
    }
}

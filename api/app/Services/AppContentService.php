<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use JsonException;

class AppContentService
{
    public const SETTING_KEY = 'app_content_bundle';

    /**
     * @throws JsonException
     */
    public function state(bool $forUpdate = false): array
    {
        $query = Setting::query()->where('key', self::SETTING_KEY);
        if ($forUpdate) {
            $query->lockForUpdate();
        }
        $setting = $query->first();

        if (! is_string($setting?->value) || $setting->value === '') {
            $defaults = config('app_content.defaults');

            return [
                'draft' => $defaults,
                'published' => $defaults,
                'draft_version' => 1,
                'published_version' => 1,
                'published_at' => null,
                'assets' => [],
            ];
        }

        $state = json_decode($setting->value, true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($state) || ! is_array($state['draft'] ?? null) || ! is_array($state['published'] ?? null)) {
            throw new \UnexpectedValueException('The saved app content is invalid.');
        }

        return array_replace([
            'draft_version' => 1,
            'published_version' => 1,
            'published_at' => null,
            'assets' => [],
        ], $state);
    }

    public function setting(): Setting
    {
        return Setting::query()->firstOrNew(['key' => self::SETTING_KEY]);
    }

    public function saveState(Setting $setting, array $state): void
    {
        $setting->value = json_encode($state, JSON_THROW_ON_ERROR);
        $setting->save();
    }

    public function adminData(): array
    {
        $state = $this->state();
        $notificationDefaults = config('app_content.defaults.notifications', []);

        foreach (['draft', 'published'] as $version) {
            $state[$version]['notifications'] = array_replace_recursive(
                $notificationDefaults,
                $state[$version]['notifications'] ?? [],
            );
        }

        return [
            'title' => 'App content',
            'draft' => $state['draft'],
            'published' => $state['published'],
            'draft_version' => $state['draft_version'],
            'published_version' => $state['published_version'],
            'published_at' => $state['published_at'],
        ];
    }

    public function publicData(): array
    {
        $state = $this->state();
        $content = $this->visibleContent($state['published']);
        $assetUrl = fn (?string $assetId): ?string => $assetId
            ? '/api/v1/app-content/assets/'.$assetId
            : null;

        foreach ($content['onboarding']['slides'] as &$slide) {
            $slide['image_url'] = $assetUrl($slide['image_asset_id'] ?? null);
        }
        unset($slide);

        $announcement = &$content['home']['announcement'];
        $announcement['image_url'] = $assetUrl($announcement['image_asset_id'] ?? null);
        unset($announcement);

        return [
            'version' => $state['published_version'],
            'published_at' => $state['published_at'],
            'onboarding' => $content['onboarding'],
            'home' => $content['home'],
            'help' => $content['help'],
            'legal' => $content['legal'],
            'feature_flags' => $content['feature_flags'],
        ];
    }

    public function notificationTemplate(string $status): ?array
    {
        $templates = array_replace_recursive(
            config('app_content.defaults.notifications', []),
            $this->state()['published']['notifications'] ?? [],
        );

        return $templates[$status] ?? null;
    }

    public function assetPath(string $assetId, bool $publishedOnly = false): ?string
    {
        $state = $this->state();
        $path = $state['assets'][$assetId] ?? null;

        if (! is_string($path) || ! Storage::disk('private')->exists($path)) {
            return null;
        }

        if ($publishedOnly && ! $this->referencesAsset($this->visibleContent($state['published']), $assetId)) {
            return null;
        }

        return Storage::disk('private')->path($path);
    }

    public function hasAsset(array $state, string $assetId): bool
    {
        return is_string($state['assets'][$assetId] ?? null)
            && Storage::disk('private')->exists($state['assets'][$assetId]);
    }

    private function referencesAsset(array $content, string $assetId): bool
    {
        foreach ($content as $key => $value) {
            if ($key === 'image_asset_id' && $value === $assetId) {
                return true;
            }

            if (is_array($value) && $this->referencesAsset($value, $assetId)) {
                return true;
            }
        }

        return false;
    }

    private function visibleContent(array $content): array
    {
        $defaults = config('app_content.defaults');

        if (! ($content['feature_flags']['home_announcements'] ?? false)
            || ! ($content['home']['announcement']['enabled'] ?? false)) {
            $content['home']['announcement'] = $defaults['home']['announcement'];
        }

        if (! ($content['feature_flags']['help_center'] ?? false)) {
            $content['help'] = $defaults['help'];
        }

        if (! ($content['feature_flags']['legal_pages'] ?? false)) {
            $content['legal'] = $defaults['legal'];
        }

        return $content;
    }
}

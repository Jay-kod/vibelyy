<?php

namespace App\Http\Controllers\Admin;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandingAssetController
{
    private const array SETTING_KEYS = [
        'icon' => 'admin_project_icon_path',
        'favicon' => 'admin_favicon_path',
    ];

    public function __invoke(string $kind): BinaryFileResponse
    {
        $key = self::SETTING_KEYS[$kind] ?? abort(404);
        $path = Setting::get($key);
        $disk = Storage::disk('private');

        $file = is_string($path) && $disk->exists($path)
            ? $disk->path($path)
            : public_path('pikit-icon.svg');

        return response()->file($file, [
            'Cache-Control' => 'no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

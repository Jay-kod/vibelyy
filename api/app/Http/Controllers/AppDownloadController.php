<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppDownloadController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $apk = public_path('downloads/pikit.apk');
        abort_unless(is_file($apk), 404);

        return response()->download(
            $apk,
            basename($request->path()),
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}

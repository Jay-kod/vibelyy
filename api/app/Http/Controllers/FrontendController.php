<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FrontendController extends Controller
{
    public function __invoke(): BinaryFileResponse
    {
        $path = public_path('index.html');
        abort_unless(is_file($path), 404);

        return response()->file($path);
    }
}

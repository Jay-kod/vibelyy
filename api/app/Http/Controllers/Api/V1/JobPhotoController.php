<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JobPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobPhotoController extends Controller
{
    /**
     * Serve a privately stored job photo via signed URL.
     */
    public function show(Request $request, JobPhoto $photo): StreamedResponse
    {
        if (! Storage::disk('private')->exists($photo->path)) {
            abort(404, 'Photo not found.');
        }

        return Storage::disk('private')->response($photo->path);
    }
}

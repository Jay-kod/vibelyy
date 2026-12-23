<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UploadAvatarRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AvatarUploadController extends Controller
{
    public function store(UploadAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        $path = $request->file('avatar')->store('profile-photos/'.$user->id, 'private');
        if ($path === false) {
            throw ValidationException::withMessages(['avatar' => ['The profile photo could not be stored.']]);
        }

        $oldPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('private')->delete($oldPath);
        }

        return response()->json([
            'user' => new \App\Http\Resources\UserResource($user->fresh()),
            'message' => 'Profile photo updated.',
        ], Response::HTTP_OK);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        $path = $user->avatar_path;
        $user->forceFill(['avatar_path' => null])->save();

        if ($path) {
            Storage::disk('private')->delete($path);
        }

        return response()->json([
            'user' => new \App\Http\Resources\UserResource($user->fresh()),
            'message' => 'Profile photo removed.',
        ], Response::HTTP_OK);
    }
}

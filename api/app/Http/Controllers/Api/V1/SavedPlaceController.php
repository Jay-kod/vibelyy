<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\SavedPlaceRequest;
use App\Models\SavedPlace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SavedPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'places' => $request->user()->savedPlaces()
                ->orderByDesc('is_default')
                ->latest()
                ->get(),
        ]);
    }

    public function store(SavedPlaceRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $isFirstPlace = ! $user->savedPlaces()->exists();

        $place = DB::transaction(function () use ($user, $data, $isFirstPlace): SavedPlace {
            $isDefault = $data['is_default'] ?? $isFirstPlace;
            if ($isDefault) {
                $user->savedPlaces()->update(['is_default' => false]);
            }

            return $user->savedPlaces()->create([
                ...$data,
                'is_default' => $isDefault,
            ]);
        });

        return response()->json(['place' => $place], Response::HTTP_CREATED);
    }

    public function update(SavedPlaceRequest $request, SavedPlace $place): JsonResponse
    {
        abort_unless($place->user_id === $request->user()->id, 404);
        $data = $request->validated();

        DB::transaction(function () use ($request, $place, $data): void {
            if ($data['is_default'] ?? false) {
                $request->user()->savedPlaces()->where('id', '<>', $place->id)->update(['is_default' => false]);
            }
            $place->update($data);
        });

        return response()->json(['place' => $place->fresh()]);
    }

    public function destroy(Request $request, SavedPlace $place): JsonResponse
    {
        abort_unless($place->user_id === $request->user()->id, 404);
        $place->delete();

        return response()->json(['message' => 'Saved place removed.']);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Jobs\CreateJobDraft;
use App\Actions\Jobs\DeleteJobDraft;
use App\Actions\Jobs\SaveJobDraft;
use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\SaveJobDraftRequest;
use App\Http\Resources\JobDraftResource;
use App\Models\JobDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class JobDraftController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', JobDraft::class);

        return JobDraftResource::collection(
            $request->user()->jobDrafts()->latest('updated_at')->get(),
        );
    }

    public function store(SaveJobDraftRequest $request, CreateJobDraft $action): JsonResponse
    {
        $this->authorize('create', JobDraft::class);
        $data = $request->validated('data') ?? [];
        $draft = $action->execute($request->user(), $data, $request->validated('creation_key'));

        return response()->json([
            'draft' => new JobDraftResource($draft),
        ], $draft->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function update(SaveJobDraftRequest $request, int $draftId, SaveJobDraft $action): JobDraftResource
    {
        $draft = $request->user()->jobDrafts()->findOrFail($draftId);
        $this->authorize('update', $draft);

        $data = $request->validated('data');
        if ($data === null) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'Draft data is required.');
        }

        return new JobDraftResource($action->execute($draft, $data));
    }

    public function destroy(Request $request, int $draftId, DeleteJobDraft $action): JsonResponse
    {
        $draft = $request->user()->jobDrafts()->findOrFail($draftId);
        $this->authorize('delete', $draft);
        $action->execute($draft);

        return response()->json([], Response::HTTP_NO_CONTENT);
    }
}

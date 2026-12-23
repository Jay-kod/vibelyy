<?php

namespace App\Actions\Jobs;

use App\Enums\PhotoType;
use App\Models\Job;
use App\Models\JobPhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class UploadJobPhoto
{
    /**
     * Upload and record a proof photo for a job.
     */
    public function execute(Job $job, User $uploader, UploadedFile $file, PhotoType $type): JobPhoto
    {
        $path = Storage::disk('private')->putFile(
            "jobs/{$job->id}/photos",
            $file
        );

        return JobPhoto::create([
            'job_id' => $job->id,
            'type' => $type,
            'path' => $path,
            'taken_by' => $uploader->id,
            'created_at' => now(),
        ]);
    }
}

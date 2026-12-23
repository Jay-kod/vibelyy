<?php

namespace App\Actions\Jobs;

use App\Enums\UserRole;
use App\Models\Job;
use App\Models\JobNote;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateJobNote
{
    public function execute(Job $job, User $admin, string $body): JobNote
    {
        if ($admin->role !== UserRole::ADMIN) {
            throw ValidationException::withMessages([
                'admin' => ['Only administrators can add internal job notes.'],
            ]);
        }

        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages([
                'body' => ['A note is required.'],
            ]);
        }

        return DB::transaction(function () use ($job, $admin, $body) {
            $note = $job->notes()->create([
                'author_id' => $admin->id,
                'body' => $body,
            ]);

            app(AuditLogger::class)->record($admin, 'job.note_added', $job, null, [
                'note_id' => $note->id,
            ]);

            return $note->load('author');
        });
    }
}

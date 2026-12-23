<?php

namespace App\Actions\Jobs;

use App\Models\JobDraft;

class SaveJobDraft
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(JobDraft $draft, array $data): JobDraft
    {
        $draft->data = $data;
        $draft->save();

        return $draft->refresh();
    }
}

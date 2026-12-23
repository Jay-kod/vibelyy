<?php

namespace App\Actions\Jobs;

use App\Events\JobDraftChanged;
use App\Models\JobDraft;

class DeleteJobDraft
{
    public function execute(JobDraft $draft): void
    {
        $draftId = $draft->id;
        $customer = $draft->user()->firstOrFail();
        $draft->delete();

        event(new JobDraftChanged(
            draftId: $draftId,
            customerId: $customer->id,
            customerName: $customer->name,
            change: 'deleted',
        ));
    }
}

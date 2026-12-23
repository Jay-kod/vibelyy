<?php

namespace App\Actions\Jobs;

use App\Events\JobDraftChanged;
use App\Models\JobDraft;
use App\Models\User;

class CreateJobDraft
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $customer, array $data = [], ?string $creationKey = null): JobDraft
    {
        $draft = $creationKey === null
            ? $customer->jobDrafts()->create(['data' => $data])
            : $customer->jobDrafts()->firstOrCreate(
                ['creation_key' => $creationKey],
                ['data' => $data],
            );

        if ($draft->wasRecentlyCreated) {
            event(new JobDraftChanged(
                draftId: $draft->id,
                customerId: $customer->id,
                customerName: $customer->name,
                change: 'created',
            ));
        }

        return $draft;
    }
}

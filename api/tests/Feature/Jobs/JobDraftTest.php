<?php

namespace Tests\Feature\Jobs;

use App\Events\JobDraftChanged;
use App\Models\JobDraft;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

class JobDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_create_list_update_and_delete_private_drafts(): void
    {
        Event::fake([JobDraftChanged::class]);
        $customer = User::factory()->create();

        $created = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/job-drafts', [
                'data' => [
                    'goods_description' => 'Parcel from the depot',
                    'dropoff_lat' => 8.8471234,
                    'dropoff_lng' => 7.8735678,
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('draft.data.goods_description', 'Parcel from the depot')
            ->assertJsonPath('draft.data.dropoff_lat', 8.8471234);

        $draftId = $created->json('draft.id');
        Event::assertDispatched(JobDraftChanged::class, fn (JobDraftChanged $event): bool => (
            $event->draftId === $draftId && $event->change === 'created'
        ));
        $storedValue = DB::table('job_drafts')->where('id', $draftId)->value('data');
        $this->assertIsString($storedValue);
        $this->assertStringNotContainsString('Parcel from the depot', $storedValue);

        $this->getJson('/api/v1/job-drafts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $draftId);

        $this->patchJson("/api/v1/job-drafts/{$draftId}", [
            'data' => [
                'goods_description' => 'Updated parcel details',
                'receiver_phone' => '+2348012345678',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.goods_description', 'Updated parcel details')
            ->assertJsonPath('data.receiver_phone', '+2348012345678');

        $this->deleteJson("/api/v1/job-drafts/{$draftId}")
            ->assertNoContent();

        Event::assertDispatched(JobDraftChanged::class, fn (JobDraftChanged $event): bool => (
            $event->draftId === $draftId && $event->change === 'deleted'
        ));
        $this->assertDatabaseMissing('job_drafts', ['id' => $draftId]);
    }

    public function test_repeating_a_draft_create_with_the_same_key_returns_the_existing_draft(): void
    {
        Event::fake([JobDraftChanged::class]);
        $customer = User::factory()->create();
        $creationKey = (string) Str::uuid();

        $created = $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/job-drafts', [
                'creation_key' => $creationKey,
                'data' => ['goods_description' => 'First payload'],
            ])
            ->assertCreated();

        $draftId = $created->json('draft.id');
        $this->postJson('/api/v1/job-drafts', [
            'creation_key' => $creationKey,
            'data' => ['goods_description' => 'Retry payload'],
        ])
            ->assertOk()
            ->assertJsonPath('draft.id', $draftId)
            ->assertJsonPath('draft.data.goods_description', 'First payload');

        $this->assertDatabaseCount('job_drafts', 1);
        Event::assertDispatchedTimes(JobDraftChanged::class, 1);
    }

    public function test_distinct_draft_creation_keys_allow_intentional_multiple_drafts(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/job-drafts', ['creation_key' => (string) Str::uuid()])
            ->assertCreated();

        $this->postJson('/api/v1/job-drafts', ['creation_key' => (string) Str::uuid()])
            ->assertCreated();

        $this->assertDatabaseCount('job_drafts', 2);
    }

    public function test_customers_cannot_read_or_change_another_customers_draft(): void
    {
        $owner = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $draft = JobDraft::query()->create([
            'user_id' => $owner->id,
            'data' => ['goods_description' => 'Private parcel information'],
        ]);

        $this->actingAs($otherCustomer, 'sanctum')
            ->getJson('/api/v1/job-drafts')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->patchJson("/api/v1/job-drafts/{$draft->id}", [
            'data' => ['goods_description' => 'Attempted change'],
        ])->assertNotFound();

        $this->deleteJson("/api/v1/job-drafts/{$draft->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('job_drafts', ['id' => $draft->id]);
    }

    public function test_job_draft_rejects_fields_outside_the_request_form_allowlist(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/job-drafts', [
                'data' => [
                    'goods_description' => 'Parcel',
                    'quote_token' => 'must-not-be-saved',
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('data');
    }

    public function test_unauthenticated_users_cannot_access_job_drafts(): void
    {
        $this->getJson('/api/v1/job-drafts')->assertUnauthorized();
        $this->postJson('/api/v1/job-drafts', [])->assertUnauthorized();
    }

    public function test_non_customer_accounts_cannot_create_or_list_job_drafts(): void
    {
        $rider = User::factory()->create(['role' => 'rider']);

        $this->actingAs($rider, 'sanctum')
            ->getJson('/api/v1/job-drafts')
            ->assertForbidden();

        $this->postJson('/api/v1/job-drafts', [])
            ->assertForbidden();
    }
}

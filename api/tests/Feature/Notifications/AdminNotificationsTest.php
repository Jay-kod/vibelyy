<?php

namespace Tests\Feature\Notifications;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_and_mark_only_their_own_notifications_read(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $otherAdmin = User::factory()->create(['role' => UserRole::ADMIN]);
        $service = app(NotificationService::class);
        $service->sendInAppNotification($admin, 'Delivery update', 'A delivery was completed.', [
            'actor_name' => 'Operations',
            'reason' => 'Handoff confirmed',
        ]);
        $service->sendInAppNotification($otherAdmin, 'Private update', 'For another admin only.');

        $listing = $this->actingAs($admin)
            ->getJson('/admin/api/sections/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('rows.0.title', 'Delivery update')
            ->assertJsonPath('rows.0.actor', 'Operations')
            ->assertJsonPath('rows.0.reason', 'Handoff confirmed')
            ->assertJsonCount(1, 'rows');

        $notificationId = $listing->json('rows.0.id');
        $this->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->patchJson("/admin/api/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('id', $notificationId);

        $this->getJson('/admin/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($otherAdmin)
            ->patchJson("/admin/api/notifications/{$notificationId}/read")
            ->assertNotFound();
    }
}

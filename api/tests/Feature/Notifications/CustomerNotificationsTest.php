<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Models\DeviceToken;
use App\Jobs\SendCustomerPushNotification;
use App\Services\FirebaseConfiguration;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class CustomerNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_list_and_mark_only_their_own_notifications_read(): void
    {
        $customer = User::factory()->create();
        $otherCustomer = User::factory()->create();
        $service = app(NotificationService::class);
        $service->sendInAppNotification($customer, 'Delivery update', 'Your parcel is moving.', ['job_id' => '42']);
        $service->sendInAppNotification($otherCustomer, 'Private update', 'Only for another account.');

        $notification = $customer->notifications()->firstOrFail();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.title', 'Delivery update')
            ->assertJsonPath('notifications.0.data.job_id', '42');

        $this->patchJson('/api/v1/me/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('id', $notification->id);

        $response = $this->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
        $this->assertNotNull($response->json('notifications.0.read_at'));

        $this->patchJson('/api/v1/me/notifications/'.$otherCustomer->notifications()->firstOrFail()->id.'/read')
            ->assertNotFound();
    }

    public function test_customer_can_mark_all_notifications_read(): void
    {
        $customer = User::factory()->create();
        $service = app(NotificationService::class);
        $service->sendInAppNotification($customer, 'First update', 'First body.');
        $service->sendInAppNotification($customer, 'Second update', 'Second body.');

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/me/notifications/read-all')
            ->assertOk();

        $this->assertSame(0, $customer->unreadNotifications()->count());
    }

    public function test_customer_notification_persists_inbox_entry_and_queues_push_with_notification_id(): void
    {
        Bus::fake();
        $firebaseConfiguration = Mockery::mock(FirebaseConfiguration::class);
        $firebaseConfiguration->shouldReceive('credentialsPath')->once()->andReturn('test-service-account.json');
        $this->app->instance(FirebaseConfiguration::class, $firebaseConfiguration);
        $customer = User::factory()->create();
        DeviceToken::create([
            'user_id' => $customer->id,
            'token' => 'registered_device_token_123',
            'platform' => 'android',
        ]);

        app(NotificationService::class)->sendCustomerNotification(
            $customer,
            'Identity verification update',
            'Your identity verification is complete.',
            ['section' => 'identity'],
        );

        $notification = $customer->notifications()->firstOrFail();
        $this->assertSame('identity', $notification->data['data']['section']);
        Bus::assertDispatched(SendCustomerPushNotification::class, function (SendCustomerPushNotification $job) use ($notification): bool {
            return $job->data['section'] === 'identity'
                && $job->data['notification_id'] === $notification->id;
        });
    }
}

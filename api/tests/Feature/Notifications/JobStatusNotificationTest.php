<?php

namespace Tests\Feature\Notifications;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\JobDraftChanged;
use App\Events\JobRiderReassigned;
use App\Events\JobStatusChanged;
use App\Jobs\SendCustomerPushNotification;
use App\Listeners\SendJobDraftNotification;
use App\Listeners\SendJobRiderReassignedNotification;
use App\Listeners\SendJobStatusNotification;
use App\Models\DeviceToken;
use App\Models\Job;
use App\Models\Setting;
use App\Models\User;
use App\Services\FirebaseConfiguration;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Mockery;
use Tests\TestCase;

class JobStatusNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_status_changed_event_triggers_notification_listener(): void
    {
        Event::fake([JobStatusChanged::class]);

        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        event(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::AWAITING_PAYMENT,
            toStatus: JobStatus::PAID,
            actor: $customer,
            note: 'Payment received'
        ));

        Event::assertDispatched(JobStatusChanged::class);
    }

    public function test_notification_service_builds_contextual_messages(): void
    {
        $service = app(NotificationService::class);
        $customer = User::factory()->create();
        $rider = User::factory()->create(['name' => 'Aliyu Garba']);

        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'reference' => 'PKT-TEST-001',
            'delivery_pin' => '9988',
        ]);

        // Rider assigned message contains rider name
        $msgAssigned = $service->buildStatusMessage($job, JobStatus::RIDER_ASSIGNED);
        $this->assertNotNull($msgAssigned);
        $this->assertStringContainsString('Aliyu Garba', $msgAssigned['body']);

        // Arrived message contains PIN
        $msgArrived = $service->buildStatusMessage($job, JobStatus::ARRIVED);
        $this->assertNotNull($msgArrived);
        $this->assertStringContainsString('9988', $msgArrived['body']);

        // Delivered message
        $msgDelivered = $service->buildStatusMessage($job, JobStatus::DELIVERED);
        $this->assertNotNull($msgDelivered);
        $this->assertStringContainsString('complete', $msgDelivered['body']);
    }

    public function test_completed_status_notifies_customer_rider_and_active_admin_with_actor_and_reason(): void
    {
        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'notification_preferences' => ['delivery_updates' => false],
        ]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Operations Admin']);
        $suspendedAdmin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::SUSPENDED,
        ]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'reference' => 'PKT-COMPLETE-01',
            'status' => JobStatus::DELIVERED,
            'delivery_pin' => '9988',
        ]);

        (new SendJobStatusNotification(app(NotificationService::class)))->handle(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::DELIVERED,
            toStatus: JobStatus::COMPLETED,
            actor: $admin,
            note: 'Customer confirmed handoff with PIN 9988',
        ));

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'data->title' => 'Delivery completed',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $rider->id,
            'data->title' => 'Delivery PKT-COMPLETE-01 updated',
        ]);
        $adminNotification = $admin->notifications()->firstOrFail();
        $this->assertSame('Operations Admin', $adminNotification->data['data']['actor_name']);
        $this->assertSame('Customer confirmed handoff with PIN [redacted]', $adminNotification->data['data']['reason']);
        $this->assertStringNotContainsString('9988', $adminNotification->data['body']);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $suspendedAdmin->id,
        ]);
    }

    public function test_new_request_awaiting_payment_creates_customer_and_admin_notifications(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'reference' => 'PKT-NEW-REQUEST',
            'status' => JobStatus::AWAITING_PAYMENT,
        ]);

        (new SendJobStatusNotification(app(NotificationService::class)))->handle(new JobStatusChanged(
            job: $job,
            fromStatus: null,
            toStatus: JobStatus::AWAITING_PAYMENT,
            actor: $customer,
            note: 'Job created',
        ));

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'data->title' => 'Request received',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'data->title' => 'Delivery PKT-NEW-REQUEST: awaiting payment',
        ]);
    }

    public function test_draft_created_and_deleted_events_notify_the_customer_and_operations(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER, 'name' => 'Draft Customer']);
        User::factory()->create(['role' => UserRole::ADMIN]);
        $listener = new SendJobDraftNotification(app(NotificationService::class));

        $listener->handle(new JobDraftChanged(
            draftId: 14,
            customerId: $customer->id,
            customerName: $customer->name,
            change: 'created',
        ));
        $listener->handle(new JobDraftChanged(
            draftId: 14,
            customerId: $customer->id,
            customerName: $customer->name,
            change: 'deleted',
        ));

        $this->assertSame(2, $customer->notifications()->count());
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'data->title' => 'Request draft deleted',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'data->title' => 'Request draft deleted',
        ]);
    }

    public function test_rider_reassignment_notifies_customer_both_riders_and_operations_with_reason(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $previousRider = User::factory()->create(['role' => UserRole::RIDER]);
        $newRider = User::factory()->create(['role' => UserRole::RIDER]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN, 'name' => 'Dispatch Admin']);

        (new SendJobRiderReassignedNotification(app(NotificationService::class)))->handle(
            new JobRiderReassigned(
                jobId: 42,
                reference: 'PKT-REASSIGN-42',
                customerId: $customer->id,
                customerName: $customer->name,
                previousRiderId: $previousRider->id,
                previousRiderName: 'Previous Rider',
                newRiderId: $newRider->id,
                newRiderName: 'New Rider',
                actorId: $admin->id,
                actorName: $admin->name,
                reason: 'Vehicle issue',
            ),
        );

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertSame(1, $previousRider->notifications()->count());
        $this->assertSame(1, $newRider->notifications()->count());
        $this->assertSame('Vehicle issue', $admin->notifications()->firstOrFail()->data['data']['reason']);
    }

    public function test_new_status_templates_are_available_when_saved_content_is_outdated(): void
    {
        Setting::query()->create([
            'key' => 'app_content_bundle',
            'value' => json_encode([
                'draft' => ['notifications' => ['paid' => ['title' => 'Custom', 'body' => 'Custom']]],
                'published' => ['notifications' => ['paid' => ['title' => 'Custom', 'body' => 'Custom']]],
            ], JSON_THROW_ON_ERROR),
        ]);
        $job = Job::factory()->create([
            'reference' => 'PKT-OLD-CONTENT',
            'status' => JobStatus::COMPLETED,
        ]);

        $message = app(NotificationService::class)->buildStatusMessage($job, JobStatus::COMPLETED);

        $this->assertNotNull($message);
        $this->assertSame('Delivery completed', $message['title']);
        $this->assertStringContainsString('PKT-OLD-CONTENT', $message['body']);
    }

    public function test_customer_delivery_preference_suppresses_status_notifications(): void
    {
        $customer = User::factory()->create([
            'notification_preferences' => ['delivery_updates' => false],
        ]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::IN_TRANSIT,
        ]);
        $service = Mockery::mock(NotificationService::class);
        $service->shouldReceive('sendOperationsNotification')->once()->andReturn(0);
        $service->shouldNotReceive('buildStatusMessage');

        (new SendJobStatusNotification($service))->handle(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::PICKED_UP,
            toStatus: JobStatus::IN_TRANSIT,
            actor: null,
        ));
    }

    public function test_delivery_preference_does_not_suppress_payment_confirmation(): void
    {
        $customer = User::factory()->create([
            'notification_preferences' => ['delivery_updates' => false],
        ]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::PAID,
        ]);

        (new SendJobStatusNotification(app(NotificationService::class)))->handle(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::AWAITING_PAYMENT,
            toStatus: JobStatus::PAID,
            actor: null,
        ));

        $this->assertSame(1, $customer->notifications()->count());
    }

    public function test_arrival_in_app_notification_does_not_store_the_delivery_pin(): void
    {
        $customer = User::factory()->create();
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'status' => JobStatus::IN_TRANSIT,
            'delivery_pin' => '9988',
        ]);

        (new SendJobStatusNotification(app(NotificationService::class)))->handle(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::IN_TRANSIT,
            toStatus: JobStatus::ARRIVED,
            actor: null,
        ));

        $notification = $customer->notifications()->firstOrFail();
        $this->assertStringNotContainsString('9988', $notification->data['body']);
        $this->assertStringContainsString('Pikit app', $notification->data['body']);
    }

    public function test_push_notification_dispatches_to_registered_devices(): void
    {
        Bus::fake();
        $firebaseConfiguration = Mockery::mock(FirebaseConfiguration::class);
        $firebaseConfiguration->shouldReceive('credentialsPath')->once()->andReturn('test-service-account.json');
        $this->app->instance(FirebaseConfiguration::class, $firebaseConfiguration);

        $service = app(NotificationService::class);
        $user = User::factory()->create();

        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'device_token_phone_1',
            'platform' => 'android',
        ]);

        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'device_token_tablet_2',
            'platform' => 'android',
        ]);

        $dispatchedCount = $service->sendPushNotification(
            $user,
            'Waybill Picked Up',
            'Rider is heading to your drop-off gate.'
        );

        $this->assertEquals(2, $dispatchedCount);
        Bus::assertDispatchedTimes(SendCustomerPushNotification::class, 2);
    }

    public function test_whatsapp_link_generator_normalizes_nigerian_numbers(): void
    {
        $service = app(NotificationService::class);

        // Standard local 080...
        $link1 = $service->generateWhatsAppLink('08031234567', 'Hello, rider is at your gate.');
        $this->assertStringContainsString('wa.me/2348031234567', $link1);
        $this->assertStringContainsString('Hello%2C+rider+is+at+your+gate.', $link1);

        // International format +234...
        $link2 = $service->generateWhatsAppLink('+2348123456789', 'Waybill update');
        $this->assertStringContainsString('wa.me/2348123456789', $link2);
    }

    public function test_rider_receives_push_notification_when_assigned_a_job(): void
    {
        Bus::fake();
        $firebaseConfiguration = Mockery::mock(FirebaseConfiguration::class);
        $firebaseConfiguration->shouldReceive('credentialsPath')->andReturn('test-service-account.json');
        $this->app->instance(FirebaseConfiguration::class, $firebaseConfiguration);

        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $rider = User::factory()->create(['role' => UserRole::RIDER]);
        DeviceToken::create([
            'user_id' => $rider->id,
            'token' => 'rider_device_token_1',
            'platform' => 'android',
        ]);

        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'rider_id' => $rider->id,
            'reference' => 'PKT-RIDER-PUSH',
            'status' => JobStatus::RIDER_ASSIGNED,
        ]);

        (new SendJobStatusNotification(app(NotificationService::class)))->handle(new JobStatusChanged(
            job: $job,
            fromStatus: JobStatus::PAID,
            toStatus: JobStatus::RIDER_ASSIGNED,
            actor: null,
        ));

        Bus::assertDispatched(SendCustomerPushNotification::class);
    }
}

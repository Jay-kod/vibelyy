<?php

namespace Tests\Feature;

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\Job;
use App\Models\User;
use App\Services\NotificationService;
use Database\Seeders\AppContentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesPngFiles;
use Tests\TestCase;

class AppContentTest extends TestCase
{
    use CreatesPngFiles;
    use RefreshDatabase;

    public function test_public_app_content_returns_published_defaults_without_notification_templates(): void
    {
        $response = $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('onboarding.slides.0.title', 'Waybill Pickup at the Depot')
            ->assertJsonPath('feature_flags.home_announcements', false);

        $this->assertArrayNotHasKey('notifications', $response->json());
    }

    public function test_demo_content_is_seeded_as_a_private_unpublished_draft(): void
    {
        Storage::fake('private');
        app(AppContentDemoSeeder::class)->run();

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $editor = $this->actingAs($admin)->getJson('/admin/api/sections/app-content')
            ->assertOk()
            ->assertJsonPath('draft_version', 2)
            ->assertJsonPath('published_version', 1)
            ->assertJsonPath('draft.onboarding.slides.0.title', 'Pickup from a Keffi depot')
            ->assertJsonPath('draft.help.faqs.2.question', 'When should I share my delivery PIN?')
            ->json();

        $assetId = $editor['draft']['onboarding']['slides'][0]['image_asset_id'];
        $this->assertTrue(Storage::disk('private')->exists('app-content/demo/depot-pickup.png'));
        $this->get('/admin/api/app-content/assets/'.$assetId)
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
        $this->get('/api/v1/app-content/assets/'.$assetId)->assertNotFound();

        $published = $this->getJson('/api/v1/app-content')->assertOk()->json();
        $this->assertSame('Waybill Pickup at the Depot', $published['onboarding']['slides'][0]['title']);
        $this->assertNull($published['onboarding']['slides'][0]['image_url']);
    }

    public function test_published_demo_hides_optional_copy_until_its_feature_flags_are_enabled(): void
    {
        Storage::fake('private');
        app(AppContentDemoSeeder::class)->run();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $editor = $this->actingAs($admin)->getJson('/admin/api/sections/app-content')->assertOk()->json();

        $this->postJson('/admin/api/app-content/publish', [
            'version' => $editor['draft_version'],
        ])->assertForbidden();

        $this->withSession($this->appContentPublishStepUp($admin))
            ->postJson('/admin/api/app-content/publish', [
                'version' => $editor['draft_version'],
            ])->assertOk();

        $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('home.announcement.title', '')
            ->assertJsonPath('help.faqs', [])
            ->assertJsonPath('legal.terms.body', '')
            ->assertJsonPath('feature_flags.legal_pages', false);

        $draft = $this->getJson('/admin/api/sections/app-content')->json();
        $content = $draft['draft'];
        $content['home']['announcement']['enabled'] = true;
        $content['feature_flags']['home_announcements'] = true;
        $content['feature_flags']['help_center'] = true;
        $content['feature_flags']['legal_pages'] = true;

        $this->postJson('/admin/api/app-content/draft', [
            'version' => $draft['draft_version'],
            'content' => $content,
        ])->assertOk();

        $draft = $this->getJson('/admin/api/sections/app-content')->json();
        $this->withSession($this->appContentPublishStepUp($admin))
            ->postJson('/admin/api/app-content/publish', [
                'version' => $draft['draft_version'],
            ])->assertOk();

        $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('home.announcement.title', 'Request a depot pickup in Keffi')
            ->assertJsonPath('help.faqs.0.question', 'What can I use Pikit for?')
            ->assertJsonPath('legal.terms.title', 'Terms of service (draft)');
    }

    public function test_admin_can_save_a_draft_then_publish_and_audit_it(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $published = $this->getJson('/api/v1/app-content')->json();
        $editor = $this->actingAs($admin)->getJson('/admin/api/sections/app-content')->assertOk()->json();
        $content = $editor['draft'];
        $content['onboarding']['slides'][0]['title'] = 'Updated welcome title';

        $this->postJson('/admin/api/app-content/draft', [
            'version' => $editor['draft_version'],
            'content' => $content,
        ])->assertOk()
            ->assertJsonPath('data.draft.onboarding.slides.0.title', 'Updated welcome title');

        $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('version', $published['version'])
            ->assertJsonPath('onboarding.slides.0.title', 'Waybill Pickup at the Depot');

        $draft = $this->getJson('/admin/api/sections/app-content')->json();
        $this->withSession($this->appContentPublishStepUp($admin))
            ->postJson('/admin/api/app-content/publish', [
                'version' => $draft['draft_version'],
            ])->assertOk()
            ->assertJsonPath('data.published.onboarding.slides.0.title', 'Updated welcome title');

        $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('onboarding.slides.0.title', 'Updated welcome title');

        $this->assertDatabaseHas('audit_logs', ['action' => 'app_content.draft_saved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'app_content.published']);
    }

    public function test_only_published_images_are_public_and_admins_can_preview_drafts(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $editor = $this->actingAs($admin)->getJson('/admin/api/sections/app-content')->assertOk()->json();
        $upload = $this->post('/admin/api/app-content/assets', [
            'image' => UploadedFile::fake()->createWithContent('welcome.png', $this->pngImage(128, 128)),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.asset_id');

        $this->get('/admin/api/app-content/assets/'.$upload)
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
        $this->get('/api/v1/app-content/assets/'.$upload)->assertNotFound();

        $content = $editor['draft'];
        $content['onboarding']['slides'][0]['image_asset_id'] = $upload;
        $content['onboarding']['slides'][0]['image_alt'] = 'A depot illustration';
        $this->postJson('/admin/api/app-content/draft', [
            'version' => $editor['draft_version'],
            'content' => $content,
        ])->assertOk();
        $this->get('/api/v1/app-content/assets/'.$upload)->assertNotFound();

        $draft = $this->getJson('/admin/api/sections/app-content')->json();
        $this->withSession($this->appContentPublishStepUp($admin))
            ->postJson('/admin/api/app-content/publish', [
                'version' => $draft['draft_version'],
            ])->assertOk();

        $publicContent = $this->getJson('/api/v1/app-content')
            ->assertOk()
            ->assertJsonPath('onboarding.slides.0.image_url', '/api/v1/app-content/assets/'.$upload);
        $this->get($publicContent->json('onboarding.slides.0.image_url'))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
    }

    public function test_invalid_notification_placeholders_and_stale_edits_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $editor = $this->actingAs($admin)->getJson('/admin/api/sections/app-content')->assertOk()->json();
        $content = $editor['draft'];
        $content['notifications']['arrived']['body'] = 'Unknown {secret} placeholder.';

        $this->postJson('/admin/api/app-content/draft', [
            'version' => $editor['draft_version'],
            'content' => $content,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('content.notifications.arrived.body');

        $content = $editor['draft'];
        $content['home']['announcement']['enabled'] = true;
        $content['home']['announcement']['title'] = 'Announcement';
        $content['home']['announcement']['body'] = 'Read this update.';
        $this->postJson('/admin/api/app-content/draft', [
            'version' => $editor['draft_version'] + 1,
            'content' => $content,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('version');
    }

    public function test_published_notification_templates_drive_customer_messages(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $job = Job::factory()->create([
            'customer_id' => $customer->id,
            'reference' => 'PKT-CMS-001',
            'status' => JobStatus::PAID,
        ]);
        $editor = $this->actingAs($admin)->getJson('/admin/api/sections/app-content')->assertOk()->json();
        $content = $editor['draft'];
        $content['notifications']['paid'] = [
            'title' => 'Custom payment receipt',
            'body' => 'Reference {reference} is paid.',
        ];

        $this->postJson('/admin/api/app-content/draft', [
            'version' => $editor['draft_version'],
            'content' => $content,
        ])->assertOk();

        $draft = $this->getJson('/admin/api/sections/app-content')->json();
        $this->withSession($this->appContentPublishStepUp($admin))
            ->postJson('/admin/api/app-content/publish', [
                'version' => $draft['draft_version'],
            ])->assertOk();

        $this->assertSame([
            'title' => 'Custom payment receipt',
            'body' => 'Reference PKT-CMS-001 is paid.',
        ], app(NotificationService::class)->buildStatusMessage($job, JobStatus::PAID));
    }

    public function test_non_admin_cannot_read_or_change_admin_app_content(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $this->actingAs($customer)
            ->getJson('/admin/api/sections/app-content')
            ->assertForbidden();

        $this->actingAs($customer)
            ->postJson('/admin/api/app-content/publish', ['version' => 1])
            ->assertForbidden();
    }

    private function appContentPublishStepUp(User $admin): array
    {
        return [
            'admin.totp.step_up' => [
                'admin_id' => $admin->id,
                'purpose' => 'app-content:publish',
                'expires_at' => now()->addMinute()->timestamp,
            ],
        ];
    }
}

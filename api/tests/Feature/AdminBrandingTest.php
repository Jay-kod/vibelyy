<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesPngFiles;
use Tests\TestCase;

class AdminBrandingTest extends TestCase
{
    use RefreshDatabase;
    use CreatesPngFiles;

    public function test_default_branding_assets_are_available_for_login_and_browser_tabs(): void
    {
        $this->get('/admin/branding-assets/icon')
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml');

        $this->get('/admin/branding-assets/favicon')
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml');
    }

    public function test_admin_can_replace_and_preview_project_icon_and_favicon(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);

        $this->actingAs($admin)
            ->post('/admin/api/actions/branding.project-icon', [
                'project_icon' => UploadedFile::fake()->createWithContent('project-icon.png', $this->pngImage(256, 256)),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.kind', 'project-icon');

        $this->post('/admin/api/actions/branding.favicon', [
            'favicon' => UploadedFile::fake()->createWithContent('favicon.png', $this->pngImage(128, 128)),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.kind', 'favicon');

        $iconPath = Setting::get('admin_project_icon_path');
        $faviconPath = Setting::get('admin_favicon_path');

        $this->post('/admin/api/actions/branding.project-icon', [
            'project_icon' => UploadedFile::fake()->createWithContent('replacement.png', $this->pngImage(128, 128)),
        ], ['Accept' => 'application/json'])->assertOk();

        $newIconPath = Setting::get('admin_project_icon_path');
        $this->assertNotSame($iconPath, $newIconPath);
        Storage::disk('private')->assertExists($newIconPath);
        Storage::disk('private')->assertExists($faviconPath);
        Storage::disk('private')->assertMissing($iconPath);
        $this->assertDatabaseHas('audit_logs', ['action' => 'branding.project_icon_updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'branding.favicon_updated']);

        $this->get('/admin/branding-assets/icon')
            ->assertOk()
            ->assertHeader('content-type', 'image/png');

        $this->getJson('/admin/api/sections/branding')
            ->assertOk()
            ->assertJsonPath('title', 'Branding')
            ->assertJsonPath('project_icon_url', '/admin/branding-assets/icon')
            ->assertJsonPath('favicon_url', '/admin/branding-assets/favicon');
    }

    public function test_branding_upload_rejects_images_outside_the_square_size_limits(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $this->actingAs($admin)
            ->post('/admin/api/actions/branding.favicon', [
                'favicon' => UploadedFile::fake()->createWithContent('favicon.png', $this->pngImage(32, 64)),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('favicon');
    }

    public function test_non_admin_cannot_upload_branding_assets(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $this->actingAs($customer)
            ->post('/admin/api/actions/branding.favicon', [
                'favicon' => UploadedFile::fake()->createWithContent('favicon.png', $this->pngImage(128, 128)),
            ], ['Accept' => 'application/json'])
            ->assertForbidden();
    }
}

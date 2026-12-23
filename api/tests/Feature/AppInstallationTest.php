<?php

namespace Tests\Feature;

use App\Models\AppInstallation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppInstallationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_report_an_installation_and_refresh_the_same_record(): void
    {
        $payload = [
            'installation_id' => 'd290f1ee-6c54-4b01-90e6-d701748f0851',
            'platform' => 'android',
            'app_version' => '0.1.0',
        ];

        $this->postJson('/api/v1/installations', $payload)
            ->assertOk()
            ->assertJson(['message' => 'Installation report received.']);

        $firstSeen = AppInstallation::query()->firstOrFail()->last_seen_at;

        $this->travel(1)->minute();

        $this->postJson('/api/v1/installations', [
            ...$payload,
            'app_version' => '0.2.0',
        ])->assertOk();

        $this->assertDatabaseCount('app_installations', 1);
        $this->assertDatabaseHas('app_installations', [
            'installation_id' => $payload['installation_id'],
            'app_version' => '0.2.0',
        ]);
        $this->assertTrue(AppInstallation::query()->firstOrFail()->last_seen_at->gt($firstSeen));
    }

    public function test_installation_report_requires_valid_identifiers_and_platform_data(): void
    {
        $this->postJson('/api/v1/installations', [
            'installation_id' => 'not-a-uuid',
            'platform' => 'unknown',
            'app_version' => str_repeat('v', 33),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['installation_id', 'platform', 'app_version']);

        $this->assertDatabaseCount('app_installations', 0);
    }
}

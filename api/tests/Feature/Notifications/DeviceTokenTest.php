<?php

namespace Tests\Feature\Notifications;

use App\Enums\UserRole;
use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_register_device_token(): void
    {
        $user = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/devices', [
                'token' => 'fcm_test_device_token_xyz_123',
                'platform' => 'android',
            ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Device token registered successfully.')
            ->assertJsonPath('device_token.platform', 'android');

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'fcm_test_device_token_xyz_123',
            'platform' => 'android',
        ]);
    }

    public function test_registering_existing_token_updates_last_used(): void
    {
        $user = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $existing = DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'fcm_reused_token',
            'platform' => 'android',
            'last_used_at' => now()->subDays(5),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/devices', [
                'token' => 'fcm_reused_token',
                'platform' => 'android',
            ])
            ->assertCreated();

        // Still exactly 1 row
        $this->assertEquals(1, DeviceToken::where('token', 'fcm_reused_token')->count());
        $this->assertTrue($existing->fresh()->last_used_at->isToday());
    }

    public function test_validates_required_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/devices', [
                'token' => '',
                'platform' => 'blackberry',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['token', 'platform']);
    }

    public function test_user_can_remove_device_token(): void
    {
        $user = User::factory()->create();

        DeviceToken::create([
            'user_id' => $user->id,
            'token' => 'token_to_remove',
            'platform' => 'android',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/v1/devices', [
                'token' => 'token_to_remove',
            ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Device token removed successfully.');

        $this->assertDatabaseMissing('device_tokens', [
            'token' => 'token_to_remove',
        ]);
    }

    public function test_unauthenticated_user_cannot_register_token(): void
    {
        $this->postJson('/api/v1/devices', [
            'token' => 'unauth_token',
            'platform' => 'android',
        ])->assertUnauthorized();
    }
}

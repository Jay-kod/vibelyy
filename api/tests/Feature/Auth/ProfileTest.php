<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_profile(): void
    {
        $response = $this->getJson('/api/v1/me');

        $response->assertUnauthorized();
    }

    public function test_authenticated_user_can_view_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Fatima Musa',
            'email' => 'fatima@example.com',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me');

        $response->assertOk()
            ->assertJson([
                'data' => [
                    'name' => 'Fatima Musa',
                    'email' => 'fatima@example.com',
                    'is_profile_complete' => false,
                ],
            ]);
    }

    public function test_user_can_complete_profile_with_phone(): void
    {
        $user = User::factory()->create([
            'phone' => null,
            'profile_completed_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/me', [
                'phone' => '+2348012345678',
            ]);

        $response->assertOk()
            ->assertJson([
                'user' => [
                    'phone' => '+2348012345678',
                    'is_profile_complete' => true,
                ],
            ]);

        $this->assertNotNull($user->fresh()->profile_completed_at);
        $this->assertEquals('+2348012345678', $user->fresh()->phone);
    }

    public function test_phone_must_be_unique_across_users(): void
    {
        User::factory()->create([
            'phone' => '+2348099999999',
        ]);

        $anotherUser = User::factory()->create([
            'phone' => null,
        ]);

        $response = $this->actingAs($anotherUser, 'sanctum')
            ->patchJson('/api/v1/me', [
                'phone' => '+2348099999999',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }
}

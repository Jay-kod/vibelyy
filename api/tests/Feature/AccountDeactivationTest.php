<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\DeviceToken;
use App\Models\Job;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AccountDeactivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_deactivation_revokes_tokens_and_retains_records_for_admin_access(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $job = Job::factory()->create(['customer_id' => $customer->id]);
        $token = $customer->createToken('current-device')->plainTextToken;
        $customer->createToken('other-device');
        DeviceToken::create([
            'user_id' => $customer->id,
            'token' => 'device_push_token_for_deactivation',
            'platform' => 'android',
        ]);

        $this->withToken($token)
            ->deleteJson('/api/v1/me')
            ->assertOk()
            ->assertJson([
                'message' => 'Your account has been deactivated. Your records remain available to administrators.',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'status' => UserStatus::SUSPENDED->value,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('jobs', [
            'id' => $job->id,
            'customer_id' => $customer->id,
        ]);
        $this->assertSame(0, $customer->fresh()->tokens()->count());
        $this->assertDatabaseMissing('device_tokens', [
            'token' => 'device_push_token_for_deactivation',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $customer->id,
            'action' => 'customer.account_deactivated',
            'subject_id' => $customer->id,
        ]);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $this->actingAs($admin)
            ->getJson('/admin/api/customers/'.$customer->id)
            ->assertOk()
            ->assertJsonPath('customer.status', UserStatus::SUSPENDED->value)
            ->assertJsonPath('jobs.0.id', $job->id);
    }

    public function test_only_customers_can_use_the_self_deactivation_endpoint(): void
    {
        $rider = User::factory()->create(['role' => UserRole::RIDER]);

        $this->actingAs($rider, 'sanctum')
            ->deleteJson('/api/v1/me')
            ->assertForbidden();

        $this->assertSame(UserStatus::ACTIVE, $rider->fresh()->status);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Seeders\TestCustomerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCustomerLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_test_customer_can_sign_in_and_use_the_customer_api(): void
    {
        $this->app['env'] = 'local';
        $this->seed(TestCustomerSeeder::class);

        $response = $this->postJson('/api/v1/auth/test-customer')
            ->assertOk()
            ->assertJsonPath('user.email', 'customer@pikit.test')
            ->assertJsonPath('user.role', UserRole::CUSTOMER->value)
            ->assertJsonPath('user.status', UserStatus::ACTIVE->value)
            ->assertJsonPath('is_profile_complete', false);

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::CUSTOMER->value);
    }

    public function test_local_test_customer_login_is_not_available_outside_local(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/api/v1/auth/test-customer')->assertNotFound();
    }

    public function test_test_customer_seeder_refuses_non_local_environments(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->seed(TestCustomerSeeder::class);
    }
}

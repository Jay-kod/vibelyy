<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class TestCustomerSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('The test customer can only be seeded when APP_ENV=local.');
        }

        $email = config('pikit.test_customer.email');

        if (! is_string($email)
            || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! str_ends_with(strtolower($email), '@pikit.test')) {
            throw new RuntimeException('The local test customer must use a valid @pikit.test address.');
        }

        $email = strtolower($email);
        $googleId = 'pikit_local_test_customer_'.hash('sha256', $email);
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user?->trashed()) {
            throw new RuntimeException('The configured test customer is soft-deleted. Restore it manually before reseeding.');
        }

        if ($user && $user->google_id !== $googleId) {
            throw new RuntimeException('The configured test customer email already belongs to a different account.');
        }

        if ($user && $user->role !== UserRole::CUSTOMER) {
            throw new RuntimeException('The configured test customer email belongs to a non-customer account.');
        }

        if (! $user) {
            $user = new User;
            $user->google_id = $googleId;
            $user->name = 'Pikit Test Customer';
            $user->email = $email;
            $user->role = UserRole::CUSTOMER;
            $user->status = UserStatus::ACTIVE;
            $user->save();
        }

        $this->command?->info("Local test customer ready: {$email}");
    }
}

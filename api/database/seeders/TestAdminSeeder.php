<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class TestAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('The test admin can only be seeded when APP_ENV=local.');
        }

        $email = config('pikit.test_admin.email');
        $password = config('pikit.test_admin.password');

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! str_ends_with(strtolower($email), '@pikit.test')) {
            throw new RuntimeException('PIKIT_TEST_ADMIN_EMAIL must be a valid address in the @pikit.test domain.');
        }

        if ($password !== null && $password !== '' && (! is_string($password) || strlen($password) < 12)) {
            throw new RuntimeException('PIKIT_TEST_ADMIN_PASSWORD must be a unique password of at least 12 characters when set.');
        }

        $email = strtolower($email);
        $googleId = 'pikit_local_test_admin_'.hash('sha256', $email);
        $user = User::withTrashed()->where('email', $email)->first();

        if ($user?->trashed()) {
            throw new RuntimeException('The configured test admin account is soft-deleted. Restore it manually before reseeding.');
        }

        if ($user && $user->google_id !== $googleId) {
            throw new RuntimeException('The configured test admin email already belongs to a different account.');
        }

        $user ??= new User;
        $user->google_id = $googleId;
        $user->name = 'Pikit Test Admin';
        $user->email = $email;
        $user->role = UserRole::ADMIN;
        $user->status = UserStatus::ACTIVE;
        if (is_string($password) && $password !== '') {
            $user->password = $password;
        }
        $user->save();

        if (is_string($password) && $password !== '') {
            $this->command?->info("Local test admin ready: {$email}");

            return;
        }

        $this->command?->info("Local test admin ready: {$email}. Sign-in is disabled until PIKIT_TEST_ADMIN_PASSWORD is configured.");
    }
}

<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProvisionAdminUser extends Command
{
    protected $signature = 'admin:provision {--confirm-production : Confirm creation of a full-access production administrator}';

    protected $description = 'Create a production administrator through a protected console prompt.';

    public function handle(): int
    {
        if (! app()->environment('production')) {
            $this->error('This command is available only in the production environment.');

            return self::FAILURE;
        }

        if (! $this->option('confirm-production')) {
            $this->error('Pass --confirm-production to confirm this production account change.');

            return self::FAILURE;
        }

        if (! $this->confirm('This creates a full-access administrator in production. Continue?', false)) {
            $this->info('No administrator was created.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->ask('Admin email')));
        $emailValidator = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:254'],
        ]);

        if ($emailValidator->fails()) {
            $this->error('Enter a valid administrator email address.');

            return self::FAILURE;
        }

        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->error('An account already uses this email. No account was changed.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Admin name'));
        if ($name === '' || mb_strlen($name) > 255) {
            $this->error('Enter an administrator name of 1 to 255 characters.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (minimum 12 characters)');
        $passwordConfirmation = $this->secret('Confirm password');

        if (! is_string($password) || strlen($password) < 12) {
            $this->error('The administrator password must contain at least 12 characters.');

            return self::FAILURE;
        }

        if (! is_string($passwordConfirmation) || ! hash_equals($password, $passwordConfirmation)) {
            $this->error('The password confirmation does not match.');

            return self::FAILURE;
        }

        $created = DB::transaction(function () use ($email, $name, $password): bool {
            if (User::withTrashed()->where('email', $email)->exists()) {
                return false;
            }

            $admin = new User;
            $admin->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => UserRole::ADMIN,
                'status' => UserStatus::ACTIVE,
            ])->save();

            return true;
        });

        if (! $created) {
            $this->error('An account already uses this email. No account was changed.');

            return self::FAILURE;
        }

        $this->info('Administrator account created. Sign in through the standard admin login page.');

        return self::SUCCESS;
    }
}

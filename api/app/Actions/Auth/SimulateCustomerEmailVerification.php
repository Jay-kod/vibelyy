<?php

namespace App\Actions\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Auth\PrototypeVerificationSimulation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SimulateCustomerEmailVerification
{
    public function __construct(
        protected AuthenticateCustomerWithPassword $authenticateCustomerWithPassword,
        protected PrototypeVerificationSimulation $verificationSimulation
    ) {}

    /**
     * @return array{user: User, token: string, is_profile_complete: bool}
     */
    public function execute(string $email, string $password, ?string $deviceName = 'web'): array
    {
        abort_unless($this->verificationSimulation->isEnabled(), 404);

        $user = User::query()->where('email', strtolower(trim($email)))->first();

        if (
            ! $user
            || $user->role !== UserRole::CUSTOMER
            || ! is_string($user->password)
            || ! Hash::check($password, $user->password)
        ) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        abort_unless($this->verificationSimulation->allows($user), 404);

        if ($user->status !== UserStatus::ACTIVE) {
            throw new AuthorizationException('This account is suspended. Contact support to restore access.');
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->authenticateCustomerWithPassword->execute(
            email: $email,
            password: $password,
            deviceName: $deviceName
        );
    }
}

<?php

namespace App\Actions\Customers;

use App\Models\User;
use App\Services\Auth\PrototypeVerificationSimulation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SimulatePhoneVerification
{
    public function __construct(
        protected PrototypeVerificationSimulation $verificationSimulation
    ) {}

    public function execute(User $user, string $phone): User
    {
        abort_unless($this->verificationSimulation->allows($user), 404);

        $mayReassignDuplicatePhones = $this->verificationSimulation->mayReassignDuplicatePhones();

        return DB::transaction(function () use ($user, $phone, $mayReassignDuplicatePhones): User {
            $otherAccountHasPhone = User::withTrashed()
                ->where('phone', $phone)
                ->whereKeyNot($user->id)
                ->exists();

            if ($otherAccountHasPhone && ! $mayReassignDuplicatePhones) {
                throw ValidationException::withMessages([
                    'phone' => ['This phone number is already associated with another account.'],
                ]);
            }

            if ($mayReassignDuplicatePhones) {
                User::withTrashed()
                    ->where('phone', $phone)
                    ->whereKeyNot($user->id)
                    ->update([
                        'phone' => null,
                        'phone_verified_at' => null,
                        'updated_at' => now(),
                    ]);
            }

            $customer = User::query()->lockForUpdate()->findOrFail($user->id);
            $customer->forceFill([
                'phone' => $phone,
                'phone_verified_at' => now(),
                'profile_completed_at' => $customer->profile_completed_at ?? now(),
            ])->save();

            return $customer->fresh();
        });
    }
}

<?php

namespace App\Actions\Riders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Rider;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Support\Facades\DB;

class CreateRider
{
    public function __construct(
        private readonly ApplyAsRider $applyAsRider,
    ) {}

    public function execute(User $admin, array $data): Rider
    {
        $rider = DB::transaction(function () use ($admin, $data): Rider {
            $user = new User([
                'google_id' => null,
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'phone' => trim($data['phone']),
                'password' => $data['password'],
            ]);
            $user->forceFill([
                'role' => UserRole::CUSTOMER,
                'status' => UserStatus::ACTIVE,
                'profile_completed_at' => now(),
            ])->save();

            $rider = $this->applyAsRider->execute($user, [
                'vehicle_type' => $data['vehicle_type'],
                'guarantor_name' => trim($data['guarantor_name']),
                'guarantor_phone' => trim($data['guarantor_phone']),
            ]);

            app(AuditLogger::class)->record($admin, 'rider.created', $rider, null, [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'vehicle_type' => $rider->vehicle_type->value,
                'status' => $rider->status->value,
                'is_available' => $rider->is_available,
            ]);

            return $rider->load('user');
        });

        $rider->user->sendEmailVerificationNotification();

        return $rider;
    }
}

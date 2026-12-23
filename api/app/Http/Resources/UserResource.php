<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $kycStatus = $this->latestKycStatus();
        $emailChangeAvailableAt = $this->emailChangeAvailableAt();
        $openRefundDetailsRequests = $this->refundDetailsRequests()
            ->where('status', 'requested')
            ->count();

        return [
            'id' => $this->id,
            'google_id' => $this->google_id,
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => $this->profilePhotoUrl(),
            'phone' => $this->phone,
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'email_change_available_at' => $emailChangeAvailableAt && $emailChangeAvailableAt->isFuture()
                ? $emailChangeAvailableAt->toISOString()
                : null,
            'email_contact_consented' => (bool) $this->email_contact_consented,
            'email_contact_consent_updated_at' => $this->email_contact_consent_updated_at?->toISOString(),
            'email_contact_consent_version' => $this->email_contact_consent_version,
            'is_email_verified' => $this->email_verified_at !== null,
            'phone_verified_at' => $this->phone_verified_at?->toISOString(),
            'is_phone_verified' => $this->phone_verified_at !== null,
            'kyc_status' => $kycStatus,
            'open_refund_details_requests_count' => $openRefundDetailsRequests,
            'account_needs_action' => $this->profile_completed_at === null
                || $this->email_verified_at === null
                || $kycStatus !== 'approved'
                || $openRefundDetailsRequests > 0,
            'notification_preferences' => $this->notification_preferences ?? ['delivery_updates' => true],
            'role' => $this->role instanceof UserRole ? $this->role->value : (string) $this->role,
            'status' => $this->status instanceof UserStatus ? $this->status->value : (string) $this->status,
            'profile_completed_at' => $this->profile_completed_at?->toISOString(),
            'is_profile_complete' => $this->profile_completed_at !== null,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

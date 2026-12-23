<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Notifications\BrevoVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmailContract
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Explicitly fillable attributes.
     * Note: role and status are never fillable from user requests.
     */
    protected $fillable = [
        'google_id',
        'name',
        'email',
        'avatar_url',
        'avatar_path',
        'phone',
        'profile_completed_at',
        'notification_preferences',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'admin_totp_secret',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'profile_completed_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'email_changed_at' => 'datetime',
            'email_contact_consented' => 'boolean',
            'email_contact_consent_updated_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'notification_preferences' => 'array',
            'password' => 'hashed',
            'admin_totp_secret' => 'encrypted',
            'admin_totp_enabled_at' => 'datetime',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new BrevoVerifyEmail);
    }

    public function profilePhotoUrl(): ?string
    {
        return $this->avatar_path
            ? URL::temporarySignedRoute('api.v1.avatars.show', now()->addMinutes(15), ['user' => $this->id])
            : $this->avatar_url;
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function googleIdentities(): HasMany
    {
        return $this->hasMany(UserGoogleIdentity::class);
    }

    public function emailChangeAvailableAt(): ?Carbon
    {
        return $this->email_changed_at?->copy()->addMonthsNoOverflow(6);
    }

    public function kycSubmissions(): HasMany
    {
        return $this->hasMany(KycSubmission::class);
    }

    public function latestKycStatus(): ?string
    {
        $status = $this->kycSubmissions()->latest('id')->value('status');

        return is_string($status) ? $status : null;
    }

    public function hasApprovedKyc(): bool
    {
        return $this->latestKycStatus() === 'approved';
    }

    public function savedPlaces(): HasMany
    {
        return $this->hasMany(SavedPlace::class);
    }

    public function refundDetailsRequests(): HasMany
    {
        return $this->hasMany(RefundDetailsRequest::class);
    }

    public function webauthnCredentials(): HasMany
    {
        return $this->hasMany(AdminWebauthnCredential::class, 'admin_id');
    }

    public function riderProfile(): HasOne
    {
        return $this->hasOne(Rider::class);
    }

    public function customerJobs(): HasMany
    {
        return $this->hasMany(Job::class, 'customer_id');
    }

    public function jobDrafts(): HasMany
    {
        return $this->hasMany(JobDraft::class);
    }

    public function riderJobs(): HasMany
    {
        return $this->hasMany(Job::class, 'rider_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id');
    }
}

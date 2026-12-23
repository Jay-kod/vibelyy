<?php

namespace App\Models;

use App\Enums\JobStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Job extends Model
{
    use HasFactory;

    /**
     * Explicitly fillable attributes.
     * Note: status is never updated directly; it must transition through Action classes.
     */
    protected $fillable = [
        'reference',
        'customer_id',
        'rider_id',
        'depot_id',
        'waybill_number',
        'goods_description',
        'size_tier_id',
        'speed_tier_id',
        'collector_name',
        'collector_phone',
        'collector_note',
        'dropoff_address',
        'dropoff_landmark',
        'dropoff_lat',
        'dropoff_lng',
        'dropoff_pin_confirmed_at',
        'pickup_ready_confirmed_at',
        'receiver_name',
        'receiver_phone',
        'distance_km',
        'subtotal_kobo',
        'total_kobo',
        'commission_kobo',
        'rider_earning_kobo',
        'delivery_pin',
        'pin_attempts',
        'delivered_at',
        'cancelled_at',
        'cancel_reason',
        'failure_reason',
    ];

    protected $hidden = [
        'delivery_pin',
    ];

    protected function casts(): array
    {
        return [
            'status' => JobStatus::class,
            'distance_km' => 'decimal:2',
            'dropoff_lat' => 'decimal:7',
            'dropoff_lng' => 'decimal:7',
            'dropoff_pin_confirmed_at' => 'datetime',
            'pickup_ready_confirmed_at' => 'datetime',
            'subtotal_kobo' => 'integer',
            'total_kobo' => 'integer',
            'verified_weight_kg' => 'decimal:2',
            'load_adjustment_kobo' => 'integer',
            'load_verified_at' => 'datetime',
            'load_approval_decided_at' => 'datetime',
            'commission_kobo' => 'integer',
            'rider_earning_kobo' => 'integer',
            'delivery_pin' => 'encrypted',
            'pin_attempts' => 'integer',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function sizeTier(): BelongsTo
    {
        return $this->belongsTo(SizeTier::class);
    }

    public function verifiedSizeTier(): BelongsTo
    {
        return $this->belongsTo(SizeTier::class, 'verified_size_tier_id');
    }

    public function loadVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'load_verified_by');
    }

    public function speedTier(): BelongsTo
    {
        return $this->belongsTo(SpeedTier::class);
    }

    public function priceLines(): HasMany
    {
        return $this->hasMany(JobPriceLine::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(JobStatusHistory::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(JobNote::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(JobPhoto::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    public function riderPayout(): HasOne
    {
        return $this->hasOne(RiderPayout::class);
    }
}

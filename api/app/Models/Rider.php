<?php

namespace App\Models;

use App\Enums\RiderStatus;
use App\Enums\VehicleType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rider extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'is_available',
        'vehicle_type',
        'id_document_path',
        'guarantor_name',
        'guarantor_phone',
    ];

    protected function casts(): array
    {
        return [
            'status' => RiderStatus::class,
            'vehicle_type' => VehicleType::class,
            'is_available' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SpeedTier extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'fee_kobo',
        'sla_minutes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'fee_kobo' => 'integer',
            'sla_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }
}

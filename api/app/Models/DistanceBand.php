<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DistanceBand extends Model
{
    use HasFactory;

    protected $fillable = [
        'min_km',
        'max_km',
        'fee_kobo',
    ];

    protected function casts(): array
    {
        return [
            'min_km' => 'decimal:2',
            'max_km' => 'decimal:2',
            'fee_kobo' => 'integer',
        ];
    }
}

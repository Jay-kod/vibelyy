<?php

namespace App\Models;

use App\Enums\PriceLineType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobPriceLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'job_id',
        'type',
        'label',
        'amount_kobo',
    ];

    protected function casts(): array
    {
        return [
            'type' => PriceLineType::class,
            'amount_kobo' => 'integer',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }
}

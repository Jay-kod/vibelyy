<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobDraft extends Model
{
    protected $fillable = [
        'user_id',
        'creation_key',
        'data',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'encrypted:array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

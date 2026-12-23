<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundDetailsRequest extends Model
{
    protected $fillable = [
        'refund_id',
        'user_id',
        'requested_by',
        'status',
        'request_note',
        'bank_name',
        'account_name',
        'account_number',
        'requested_at',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'bank_name' => 'encrypted',
            'account_name' => 'encrypted',
            'account_number' => 'encrypted',
            'requested_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

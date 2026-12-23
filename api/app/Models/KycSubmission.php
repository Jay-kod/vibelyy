<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KycSubmission extends Model
{
    public const CONSENT_VERSION = 'kyc-v1';

    protected $fillable = [
        'user_id',
        'id_type',
        'id_number',
        'id_number_digest',
        'document_path',
        'document_sha256',
        'status',
        'consented_at',
        'consent_version',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'id_number' => 'encrypted',
            'consented_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

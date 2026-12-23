<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class JobNote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'job_id',
        'author_id',
        'body',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Job notes are append-only.'));
        static::deleting(fn () => throw new LogicException('Job notes are append-only.'));
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}

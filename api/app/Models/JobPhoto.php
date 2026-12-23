<?php

namespace App\Models;

use App\Enums\PhotoType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class JobPhoto extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'job_id',
        'type',
        'path',
        'taken_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => PhotoType::class,
            'created_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    public function takenByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    /**
     * Get a temporary signed URL for secure viewing.
     */
    public function getTemporaryUrl(int $minutes = 60): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'api.v1.job-photos.show',
            now()->addMinutes($minutes),
            ['photo' => $this->id]
        );
    }
}

<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthMediaAsset extends Model
{
    protected $table = 'growth_media_assets';

    protected $fillable = [
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'sha256',
        'alt_text',
        'caption',
        'retention_until',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'retention_until' => 'immutable_datetime',
        ];
    }

    /**
     * Only accept normalized paths inside the private Growth media directory.
     * The storage disk's path() method does not normalize traversal segments.
     */
    public function hasSafePrivateStoragePath(): bool
    {
        if ($this->disk !== 'local') {
            return false;
        }

        $segments = explode('/', (string) $this->path);
        if (count($segments) < 3 || $segments[0] !== 'growth' || $segments[1] !== 'media') {
            return false;
        }

        foreach (array_slice($segments, 2) as $segment) {
            if ($segment === '' || preg_match('/\\A[A-Za-z0-9][A-Za-z0-9._-]*\\z/', $segment) !== 1) {
                return false;
            }
        }

        return true;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

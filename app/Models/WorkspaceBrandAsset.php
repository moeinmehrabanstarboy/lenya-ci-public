<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class WorkspaceBrandAsset extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'variant',
        'revision',
        'disk',
        'path',
        'mime_type',
        'size_bytes',
        'sha256',
        'original_name',
        'width',
        'height',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Workspace brand assets are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Workspace brand assets are immutable.');
        });
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

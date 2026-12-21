<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FixedAssetEvent extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'fixed_asset_id',
        'revision',
        'event_type',
        'from_status',
        'to_status',
        'payload',
        'idempotency_key',
        'actor_id',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Fixed asset events are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Fixed asset events cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

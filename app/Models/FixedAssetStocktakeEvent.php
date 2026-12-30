<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FixedAssetStocktakeEvent extends Model
{
    use HasTenantScope;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'stocktake_id',
        'revision',
        'event_type',
        'payload',
        'idempotency_key',
        'actor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(FixedAssetStocktake::class, 'stocktake_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Fixed asset stocktake events are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Fixed asset stocktake events are immutable.');
        });
    }
}

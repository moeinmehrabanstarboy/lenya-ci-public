<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class UserPointsLedger extends Model
{
    protected $table = 'user_points_ledger';

    protected $fillable = [
        'user_id', 'entry_type', 'points_delta', 'balance_after', 'operation_key',
        'idempotency_key', 'source_type', 'source_id', 'source_ledger_id',
        'actor_user_id', 'reason', 'metadata', 'expires_at', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'points_delta' => 'integer',
            'balance_after' => 'integer',
            'metadata' => 'array',
            'expires_at' => 'immutable_datetime',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function sourceLot(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_ledger_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(self::class, 'source_ledger_id');
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Platform points ledger entries are append-only.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Platform points ledger entries are append-only.');
        });
    }
}

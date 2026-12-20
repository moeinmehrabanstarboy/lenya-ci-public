<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class LenyaClubXpLedger extends Model
{
    protected $table = 'lenya_club_xp_ledger';

    protected $fillable = [
        'user_id',
        'xp_delta',
        'operation_key',
        'source_type',
        'source_id',
        'actor_user_id',
        'description',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'xp_delta' => 'integer',
            'source_id' => 'integer',
            'metadata' => 'array',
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

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Lenya Club XP ledger entries are append-only.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Lenya Club XP ledger entries are append-only.');
        });
    }
}

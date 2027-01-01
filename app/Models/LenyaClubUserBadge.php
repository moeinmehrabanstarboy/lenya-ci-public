<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class LenyaClubUserBadge extends Model
{
    protected $table = 'lenya_club_user_badges';

    protected $fillable = ['user_id', 'badge_id', 'earned_at', 'metadata'];

    protected function casts(): array
    {
        return [
            'earned_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    public function badge(): BelongsTo
    {
        return $this->belongsTo(LenyaClubBadge::class, 'badge_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Lenya Club badge awards are append-only.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Lenya Club badge awards are append-only.');
        });
    }
}

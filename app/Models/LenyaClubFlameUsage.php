<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LenyaClubFlameUsage extends Model
{
    protected $table = 'lenya_club_flame_usage';

    protected $fillable = [
        'user_id',
        'usage_date',
        'request_key',
        'reserved_at',
    ];

    protected function casts(): array
    {
        return [
            'usage_date' => 'immutable_date',
            'reserved_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

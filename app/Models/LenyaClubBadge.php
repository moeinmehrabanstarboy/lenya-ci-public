<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LenyaClubBadge extends Model
{
    protected $table = 'lenya_club_badges';

    protected $fillable = [
        'badge_key',
        'title',
        'description',
        'icon',
        'criteria',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function awards(): HasMany
    {
        return $this->hasMany(LenyaClubUserBadge::class, 'badge_id');
    }
}

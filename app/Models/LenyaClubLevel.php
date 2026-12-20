<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LenyaClubLevel extends Model
{
    protected $fillable = [
        'level_key',
        'title',
        'min_xp',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_xp' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}

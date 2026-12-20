<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class LenyaClubPosterTemplate extends Model
{
    protected $table = 'lenya_club_poster_templates';

    protected $fillable = [
        'template_key',
        'title',
        'description',
        'category',
        'accent_color',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function posters(): HasMany
    {
        return $this->hasMany(LenyaClubPoster::class, 'template_id');
    }
}

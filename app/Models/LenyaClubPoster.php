<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LenyaClubPoster extends Model
{
    protected $table = 'lenya_club_posters';

    protected $fillable = [
        'user_id',
        'template_id',
        'title',
        'canvas_size',
        'design_data',
    ];

    protected function casts(): array
    {
        return [
            'design_data' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(LenyaClubPosterTemplate::class, 'template_id');
    }
}

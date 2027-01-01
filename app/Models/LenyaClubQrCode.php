<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class LenyaClubQrCode extends Model
{
    protected $table = 'lenya_club_qr_codes';

    protected $fillable = [
        'user_id',
        'title',
        'payload',
        'foreground_color',
        'background_color',
        'image_size',
    ];

    protected function casts(): array
    {
        return [
            'image_size' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

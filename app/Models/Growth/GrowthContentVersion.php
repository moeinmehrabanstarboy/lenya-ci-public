<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthContentVersion extends Model
{
    protected $table = 'growth_content_versions';

    protected $fillable = [
        'landing_page_id', 'version_number', 'snapshot', 'editor_id', 'change_note',
    ];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(GrowthLandingPage::class, 'landing_page_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_id');
    }
}

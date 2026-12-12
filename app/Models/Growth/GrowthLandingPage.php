<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthLandingPage extends Model
{
    protected $table = 'growth_landing_pages';

    protected $fillable = [
        'industry_id', 'slug', 'title', 'meta_title', 'meta_description',
        'sections', 'status', 'published_at', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['sections' => 'array', 'published_at' => 'immutable_datetime'];
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(GrowthIndustry::class, 'industry_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(GrowthContentVersion::class, 'landing_page_id')->orderByDesc('version_number');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

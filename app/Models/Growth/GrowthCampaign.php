<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class GrowthCampaign extends Model
{
    protected $table = 'growth_campaigns';

    protected $fillable = [
        'industry_id', 'name', 'slug', 'objective', 'channel', 'status',
        'budget_minor', 'currency', 'utm_source', 'utm_medium', 'utm_campaign',
        'utm_term', 'utm_content', 'starts_at', 'ends_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(GrowthIndustry::class, 'industry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(GrowthLead::class, 'campaign_id');
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(GrowthTrackingEvent::class, 'campaign_id');
    }

    public function spends(): HasMany
    {
        return $this->hasMany(GrowthCampaignSpend::class, 'campaign_id');
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(GrowthConversion::class, 'campaign_id');
    }

    public function spendReversals(): HasManyThrough
    {
        return $this->hasManyThrough(
            GrowthCampaignSpendReversal::class,
            GrowthCampaignSpend::class,
            'campaign_id',
            'campaign_spend_id',
            'id',
            'id',
        );
    }
}

<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthTrackingEvent extends Model
{
    protected $table = 'growth_tracking_events';

    protected $fillable = [
        'event_uuid', 'event_name', 'visitor_key', 'session_key', 'industry_id',
        'campaign_id', 'page_path', 'referrer_host', 'utm', 'properties', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'utm' => 'array',
            'properties' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(GrowthIndustry::class, 'industry_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(GrowthCampaign::class, 'campaign_id');
    }
}

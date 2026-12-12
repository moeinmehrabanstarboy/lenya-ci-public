<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthConversion extends Model
{
    protected $table = 'growth_conversions';

    protected $fillable = [
        'lead_id', 'campaign_id', 'conversion_type', 'value_minor', 'currency',
        'converted_at', 'attribution',
    ];

    protected function casts(): array
    {
        return [
            'converted_at' => 'immutable_datetime',
            'attribution' => 'array',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(GrowthLead::class, 'lead_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(GrowthCampaign::class, 'campaign_id');
    }
}

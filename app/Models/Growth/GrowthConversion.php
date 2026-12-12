<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\User;

class GrowthConversion extends Model
{
    protected $table = 'growth_conversions';

    protected $fillable = [
        'lead_id', 'campaign_id', 'conversion_type', 'value_minor', 'currency',
        'converted_at', 'attribution', 'idempotency_key', 'reference', 'recorded_by',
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

    public function reversals(): HasMany
    {
        return $this->hasMany(GrowthConversionReversal::class, 'growth_conversion_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

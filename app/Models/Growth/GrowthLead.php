<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthLead extends Model
{
    protected $table = 'growth_leads';

    protected $fillable = [
        'industry_id', 'campaign_id', 'name', 'email', 'phone', 'company',
        'source', 'stage', 'score', 'status', 'lost_reason', 'next_follow_up_at',
        'qualified_at', 'won_at', 'lost_at', 'attribution', 'assigned_to', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'attribution' => 'array',
            'next_follow_up_at' => 'immutable_datetime',
            'qualified_at' => 'immutable_datetime',
            'won_at' => 'immutable_datetime',
            'lost_at' => 'immutable_datetime',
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

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(GrowthLeadActivity::class, 'lead_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(GrowthLeadNote::class, 'lead_id');
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(GrowthConversion::class, 'lead_id');
    }
}

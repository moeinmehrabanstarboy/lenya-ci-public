<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthIndustry extends Model
{
    protected $table = 'growth_industries';

    protected $fillable = [
        'slug', 'name', 'name_fa', 'description', 'audience', 'pain_points',
        'value_proposition', 'capabilities', 'agent_scenarios', 'status', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'audience' => 'array',
            'pain_points' => 'array',
            'value_proposition' => 'array',
            'capabilities' => 'array',
            'agent_scenarios' => 'array',
        ];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(GrowthCampaign::class, 'industry_id');
    }

    public function landingPages(): HasMany
    {
        return $this->hasMany(GrowthLandingPage::class, 'industry_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(GrowthLead::class, 'industry_id');
    }
}

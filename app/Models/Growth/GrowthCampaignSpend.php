<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GrowthCampaignSpend extends Model
{
    protected $table = 'growth_campaign_spends';

    protected $fillable = [
        'campaign_id', 'amount_minor', 'currency', 'spent_at', 'description',
        'reference', 'idempotency_key', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'spent_at' => 'immutable_datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(GrowthCampaign::class, 'campaign_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(GrowthCampaignSpendReversal::class, 'campaign_spend_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GrowthCampaignSpendReceipt::class, 'campaign_spend_id');
    }
}

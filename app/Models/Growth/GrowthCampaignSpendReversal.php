<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthCampaignSpendReversal extends Model
{
    protected $table = 'growth_campaign_spend_reversals';

    protected $fillable = [
        'campaign_spend_id',
        'amount_minor',
        'currency',
        'reason',
        'reference',
        'idempotency_key',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    public function spend(): BelongsTo
    {
        return $this->belongsTo(GrowthCampaignSpend::class, 'campaign_spend_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthCampaignSpendReceipt extends Model
{
    protected $table = 'growth_campaign_spend_receipts';

    protected $fillable = [
        'campaign_spend_id',
        'original_name',
        'stored_path',
        'mime_type',
        'size_bytes',
        'sha256',
        'description',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function spend(): BelongsTo
    {
        return $this->belongsTo(GrowthCampaignSpend::class, 'campaign_spend_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

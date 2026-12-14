<?php

namespace App\Models\Growth;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GrowthConversionReversal extends Model
{
    protected $table = 'growth_conversion_reversals';

    protected $fillable = [
        'growth_conversion_id',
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

    public function conversion(): BelongsTo
    {
        return $this->belongsTo(GrowthConversion::class, 'growth_conversion_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

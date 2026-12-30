<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedAssetStocktakeItem extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'stocktake_id',
        'fixed_asset_id',
        'asset_code_snapshot',
        'asset_name_snapshot',
        'recorded_status_snapshot',
        'result',
        'observed_condition',
        'observed_location',
        'observed_custodian_user_id',
        'notes',
        'revision',
        'counted_by',
        'counted_at',
        'resolution_status',
        'resolution_action',
        'resolution_reference',
        'resolution_note',
        'resolution_revision',
        'resolved_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'counted_at' => 'immutable_datetime',
            'resolution_revision' => 'integer',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(FixedAssetStocktake::class, 'stocktake_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function observedCustodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'observed_custodian_user_id');
    }
}

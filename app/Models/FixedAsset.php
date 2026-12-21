<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAsset extends Model
{
    use HasTenantScope;

    public const STATUSES = ['active', 'idle', 'maintenance', 'disposed'];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'custodian_user_id',
        'created_by',
        'asset_code',
        'name',
        'category',
        'manufacturer',
        'model',
        'serial_number',
        'acquired_on',
        'acquisition_cost',
        'currency',
        'source_reference',
        'location',
        'status',
        'disposed_at',
        'disposed_reason',
        'notes',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'immutable_date',
            'disposed_at' => 'immutable_date',
            'acquisition_cost' => 'decimal:4',
            'revision' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FixedAssetEvent::class, 'fixed_asset_id');
    }
}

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
        'last_verified_at',
        'last_verified_by',
        'last_verification_status',
        'last_verification_condition',
        'last_verification_location',
        'last_verification_custodian_user_id',
        'last_verification_note',
        'notes',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'immutable_date',
            'disposed_at' => 'immutable_date',
            'last_verified_at' => 'immutable_datetime',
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

    public function lastVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_verified_by');
    }

    public function lastVerificationCustodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_verification_custodian_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FixedAssetEvent::class, 'fixed_asset_id');
    }
}

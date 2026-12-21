<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalMaintenanceRecord extends Model
{
    use HasTenantScope;

    public const TYPES = ['inspection', 'preventive', 'repair'];

    public const STATUSES = ['scheduled', 'in_progress', 'completed', 'cancelled'];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'branch_id',
        'rental_asset_id',
        'created_by',
        'maintenance_type',
        'title',
        'status',
        'priority',
        'starts_on',
        'ends_on',
        'condition_before',
        'condition_after',
        'asset_status_before',
        'external_reference',
        'notes',
        'completed_on',
        'idempotency_key',
        'payload_hash',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'completed_on' => 'immutable_date',
            'revision' => 'integer',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(RentalAsset::class, 'rental_asset_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

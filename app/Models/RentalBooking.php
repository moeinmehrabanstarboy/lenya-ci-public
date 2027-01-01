<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalBooking extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'rental_asset_id', 'customer_party_id',
        'created_by', 'customer_name', 'customer_phone', 'customer_email',
        'start_date', 'expected_return_date', 'daily_rate_snapshot',
        'late_fee_per_day_snapshot', 'security_deposit_snapshot', 'currency',
        'status', 'notes', 'revision', 'idempotency_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'expected_return_date' => 'immutable_date',
            'daily_rate_snapshot' => 'decimal:4',
            'late_fee_per_day_snapshot' => 'decimal:4',
            'security_deposit_snapshot' => 'decimal:4',
            'revision' => 'integer',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(RentalAsset::class, 'rental_asset_id');
    }
}

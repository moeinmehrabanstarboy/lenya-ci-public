<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalAsset extends Model
{
    use HasTenantScope;

    public const STATUSES = ['available', 'rented', 'maintenance', 'retired'];

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'created_by',
        'asset_code', 'name', 'category', 'serial_number',
        'daily_rate', 'late_fee_per_day', 'security_deposit_amount',
        'currency', 'status', 'asset_condition', 'location', 'notes', 'revision',
    ];

    protected function casts(): array
    {
        return [
            'daily_rate' => 'decimal:4',
            'late_fee_per_day' => 'decimal:4',
            'security_deposit_amount' => 'decimal:4',
            'revision' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}

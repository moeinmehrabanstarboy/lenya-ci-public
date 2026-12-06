<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManufacturingBom extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'product_id', 'version', 'status',
        'output_quantity', 'yield_percent', 'allowed_scrap_percent',
        'valid_from', 'valid_until', 'notes', 'idempotency_key', 'payload_hash',
        'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'output_quantity' => 'decimal:4',
            'yield_percent' => 'decimal:4',
            'allowed_scrap_percent' => 'decimal:4',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(OperationsProduct::class, 'product_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ManufacturingBomItem::class, 'bom_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(ManufacturingBomOperation::class, 'bom_id')->orderBy('sequence');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManufacturingProductionOrder extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'branch_id', 'product_id', 'bom_id',
        'warehouse_id', 'work_center_id', 'order_number', 'planned_quantity',
        'allowed_scrap_percent', 'produced_quantity', 'status',
        'planned_start_on', 'planned_finish_on', 'started_at', 'completed_at',
        'cancelled_at', 'idempotency_key', 'payload_hash', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'planned_quantity' => 'decimal:4',
            'allowed_scrap_percent' => 'decimal:4',
            'produced_quantity' => 'decimal:4',
            'planned_start_on' => 'date',
            'planned_finish_on' => 'date',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(OperationsProduct::class, 'product_id');
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(ManufacturingBom::class, 'bom_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(OperationsWarehouse::class, 'warehouse_id');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(ManufacturingProductionOrderMaterial::class, 'production_order_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(ManufacturingProductionOrderOperation::class, 'production_order_id')->orderBy('sequence');
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(ManufacturingProductionOutput::class, 'production_order_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ManufacturingOrderEvent::class, 'production_order_id');
    }
}

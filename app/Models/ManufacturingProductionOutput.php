<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingProductionOutput extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'production_order_id', 'product_id', 'warehouse_id',
        'quantity', 'scrap_quantity', 'inventory_movement_id',
        'idempotency_key', 'payload_hash', 'created_by',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'scrap_quantity' => 'decimal:4'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ManufacturingProductionOrder::class, 'production_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(OperationsProduct::class, 'product_id');
    }
}

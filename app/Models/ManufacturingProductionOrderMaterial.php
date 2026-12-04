<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturingProductionOrderMaterial extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'workspace_id', 'production_order_id', 'bom_item_id',
        'product_id', 'warehouse_id', 'bom_level', 'required_quantity',
        'allowed_scrap_quantity', 'reserved_quantity', 'consumed_quantity', 'scrap_quantity',
    ];

    protected function casts(): array
    {
        return [
            'required_quantity' => 'decimal:4',
            'allowed_scrap_quantity' => 'decimal:4',
            'reserved_quantity' => 'decimal:4',
            'consumed_quantity' => 'decimal:4',
            'scrap_quantity' => 'decimal:4',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ManufacturingProductionOrder::class, 'production_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(OperationsProduct::class, 'product_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(OperationsWarehouse::class, 'warehouse_id');
    }
}
